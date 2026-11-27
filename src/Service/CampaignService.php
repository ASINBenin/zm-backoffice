<?php declare(strict_types=1);

namespace Monarc\BackOffice\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\Expr\Comparison;
use Monarc\BackOffice\Entity\Campaign;
use Monarc\BackOffice\Entity\CampaignParticipant;
use Monarc\BackOffice\Entity\Client;
use Monarc\BackOffice\Table\CampaignTable;
use Monarc\BackOffice\Table\ClientTable;
use Monarc\Core\Entity\Model;
use Monarc\Core\Entity\User;
use Monarc\Core\Exception\Exception;
use Monarc\Core\InputFormatter\FormattedInputParams;
use Monarc\Core\Service\ConnectedUserService;
use Monarc\Core\Table\ModelTable;

class CampaignService
{
    private User $connectedUser;

    public function __construct(
        private CampaignTable $campaignTable,
        private ClientTable $clientTable,
        private ModelTable $modelTable,
        private CampaignNotificationService $campaignNotificationService,
        ConnectedUserService $connectedUserService
    ) {
        $this->connectedUser = $connectedUserService->getConnectedUser();
    }

    /**
     * Campagnes d'une page de la liste.
     */
    public function getList(FormattedInputParams $params): array
    {
        $result = [];
        /** @var Campaign $campaign */
        foreach ($this->campaignTable->findByParams($params) as $campaign) {
            $result[] = $this->getPreparedCampaignData($campaign);
        }

        return $result;
    }

    /**
     * Nombre total de campagnes pour la pagination.
     */
    public function getCount(FormattedInputParams $params): int
    {
        return $this->campaignTable->countByParams($params);
    }

    /**
     * Détail d'une campagne.
     */
    public function getCampaignData(int $id): array
    {
        /** @var Campaign $campaign */
        $campaign = $this->campaignTable->findById($id);

        return $this->getPreparedCampaignData($campaign);
    }

    /**
     * Entités pouvant être invitées à une campagne.
     */
    public function getSelectableClients(FormattedInputParams $params): array
    {
        return array_map(static fn (Client $client) => [
            'id' => $client->getId(),
            'name' => $client->getName(),
            'proxyAlias' => $client->getProxyAlias(),
        ], $this->clientTable->findByParams($params));
    }

    /**
     * Nombre total d'entités invitables pour la pagination.
     */
    public function getSelectableClientsCount(FormattedInputParams $params): int
    {
        return $this->clientTable->countByParams($params);
    }

    /**
     * Modèles pouvant servir à une nouvelle campagne.
     */
    public function getSelectableModels(FormattedInputParams $params): array
    {
        $language = $this->connectedUser->getLanguage();

        return array_map(static fn (Model $model) => [
            'id' => $model->getId(),
            'label' => $model->getLabel($language),
        ], $this->modelTable->findByParams($this->withSelectableModelsFilter($params)));
    }

    /**
     * Nombre total de modèles choisissables pour la pagination.
     */
    public function getSelectableModelsCount(FormattedInputParams $params): int
    {
        return $this->modelTable->countByParams($this->withSelectableModelsFilter($params));
    }

    /**
     * Crée une campagne en brouillon.
     */
    public function create(array $data): Campaign
    {
        $campaign = (new Campaign())->setCreator($this->connectedUser->getEmail());
        $this->fillCampaign($campaign, $data);

        $this->campaignTable->save($campaign);

        return $campaign;
    }

    /**
     * Modifie une campagne. Une fois publiée, les entités travaillent déjà dessus : le modèle, le début et les entités
     * ne changent plus (les entités s'ajoutent par addParticipants).
     */
    public function update(int $id, array $data): void
    {
        /** @var Campaign $campaign */
        $campaign = $this->campaignTable->findById($id);
        if ($campaign->isClosed()) {
            throw new Exception('Une campagne clôturée ne peut plus être modifiée.', 412);
        }

        $isEndDateExtended = false;
        if ($campaign->isDraft()) {
            $this->fillCampaign($campaign, $data);
        } else {
            $isEndDateExtended = $this->fillPublishedCampaign($campaign, $data);
        }
        $campaign->setUpdater($this->connectedUser->getEmail());

        $this->campaignTable->save($campaign);
        if ($isEndDateExtended) {
            $this->campaignNotificationService->notifyEndDateExtended($campaign);
        }
    }

    /**
     * Invite des entités à une campagne publiée, avec les mêmes dates que les autres.
     *
     * @param int[] $clientIds
     */
    public function addParticipants(int $id, array $clientIds): void
    {
        /** @var Campaign $campaign */
        $campaign = $this->campaignTable->findById($id);
        if (!$campaign->isPublished()) {
            throw new Exception('Des entités peuvent être ajoutées seulement à une campagne publiée.', 412);
        }
        if ($campaign->getEndDate() < new DateTimeImmutable('today')) {
            throw new Exception('La campagne est terminée : repoussez sa date de fin avant d\'inviter une entité.', 412);
        }
        if ($clientIds === []) {
            throw new Exception('Choisissez au moins une entité.', 412);
        }

        $invitedIds = array_map(
            static fn (CampaignParticipant $participant) => $participant->getClient()->getId(),
            $campaign->getParticipants()->toArray()
        );
        $added = [];
        foreach ($this->findClients($clientIds) as $client) {
            if (\in_array($client->getId(), $invitedIds, true)) {
                throw new Exception(sprintf('L\'entité %s est déjà invitée.', $client->getName()), 412);
            }
            $added[] = (new CampaignParticipant($campaign, $client))->setCreator($this->connectedUser->getEmail());
        }

        $this->campaignTable->save($campaign);
        $this->campaignNotificationService->notifyInvited($campaign, $added);
    }

    /**
     * Supprime un brouillon.
     */
    public function delete(int $id): void
    {
        $this->campaignTable->remove($this->getDraftCampaign($id));
    }

    /**
     * Publie un brouillon et fige les échelles du modèle : toutes les entités évaluent sur les mêmes échelles.
     */
    public function publish(int $id): void
    {
        $campaign = $this->getDraftCampaign($id);
        if ($campaign->getParticipants()->isEmpty()) {
            throw new Exception('Invitez au moins une entité avant de publier la campagne.', 412);
        }
        if ($campaign->getStartDate() < new DateTimeImmutable('today')) {
            throw new Exception('La date de début est passée : modifiez-la avant de publier.', 412);
        }

        $model = $this->validateModel($campaign->getModelId());
        $model->setAreScalesUpdatable(false)->setUpdater($this->connectedUser->getEmail());
        $this->modelTable->save($model);

        $campaign->publish()->setUpdater($this->connectedUser->getEmail());
        $this->campaignTable->save($campaign);
        $this->campaignNotificationService->notifyPublished($campaign);
    }

    /**
     * Clôture définitivement une campagne publiée.
     */
    public function close(int $id): void
    {
        /** @var Campaign $campaign */
        $campaign = $this->campaignTable->findById($id);
        if (!$campaign->isPublished()) {
            throw new Exception('Seule une campagne publiée peut être clôturée.', 412);
        }

        $campaign->close()->setUpdater($this->connectedUser->getEmail());
        $this->campaignTable->save($campaign);
        $this->campaignNotificationService->notifyClosed($campaign);
    }

    /**
     * Les entités travaillent sur le modèle d'une campagne publiée ou clôturée : il ne doit plus changer.
     * Pour le faire évoluer, on le duplique.
     */
    public function assertModelIsEditable(int $modelId): void
    {
        $campaign = $this->campaignTable->findOneNotDraftByModelId($modelId);
        if ($campaign !== null) {
            throw new Exception(
                sprintf(
                    'Ce modèle est figé : il est utilisé par la campagne « %s ». Dupliquez-le pour le modifier.',
                    $campaign->getLabel()
                ),
                412
            );
        }
    }

    /**
     * Campagne en brouillon, seule à pouvoir être supprimée ou publiée.
     */
    private function getDraftCampaign(int $id): Campaign
    {
        /** @var Campaign $campaign */
        $campaign = $this->campaignTable->findById($id);
        if (!$campaign->isDraft()) {
            throw new Exception('Seule une campagne en brouillon peut être supprimée ou publiée.', 412);
        }

        return $campaign;
    }

    /**
     * Applique les données saisies après contrôle des dates et du modèle.
     */
    private function fillCampaign(Campaign $campaign, array $data): void
    {
        $startDate = $this->toDate($data['startDate']);
        $endDate = $this->toDate($data['endDate']);
        if ($startDate > $endDate) {
            throw new Exception('La date de début doit précéder la date de fin.', 412);
        }
        if ($startDate < new DateTimeImmutable('today')) {
            throw new Exception('La date de début ne peut pas être passée.', 412);
        }

        $this->validateModel((int)$data['modelId']);

        $campaign->setLabel($data['label'])
            ->setDescription($data['description'] ?? null)
            ->setModelId((int)$data['modelId'])
            ->setDates($startDate, $endDate)
            ->setIsSignatureRequired((bool)($data['isSignatureRequired'] ?? false));

        $this->setParticipants($campaign, $data['clientIds'] ?? []);
    }

    /**
     * Campagne publiée : la fin peut seulement être repoussée (des entités ont pu s'organiser sur l'échéance
     * annoncée) et la signature seulement retirée (des rapports ont pu être envoyés sans).
     * Renvoie si la fin a été repoussée.
     */
    private function fillPublishedCampaign(Campaign $campaign, array $data): bool
    {
        $isSignatureRequired = (bool)($data['isSignatureRequired'] ?? false);
        if ($isSignatureRequired && !$campaign->isSignatureRequired()) {
            throw new Exception('La signature ne peut plus être exigée après la publication.', 412);
        }

        $endDate = $this->toDate($data['endDate']);
        if ($endDate < $campaign->getEndDate()) {
            throw new Exception('La date de fin peut seulement être repoussée, pas avancée.', 412);
        }
        $isEndDateExtended = $endDate > $campaign->getEndDate();
        if ($isEndDateExtended && $endDate < new DateTimeImmutable('today')) {
            throw new Exception('La date de fin ne peut pas être passée.', 412);
        }

        $campaign->setLabel($data['label'])
            ->setDescription($data['description'] ?? null)
            ->setIsSignatureRequired($isSignatureRequired)
            ->setDates($campaign->getStartDate(), $endDate);

        return $isEndDateExtended;
    }

    /**
     * Modèle actif et spécifique. Plusieurs campagnes peuvent l'utiliser.
     */
    private function validateModel(int $modelId): Model
    {
        /** @var Model|null $model */
        $model = $this->modelTable->findById($modelId, false);
        if ($model === null || $model->getAnr() === null || $model->getStatus() !== Model::STATUS_ACTIVE) {
            throw new Exception('Le modèle choisi n\'existe pas.', 412);
        }
        if ($model->isGeneric()) {
            throw new Exception(
                'Le modèle d\'une campagne doit être spécifique : un modèle générique est visible par toutes les entités.',
                412
            );
        }

        return $model;
    }

    /**
     * Ajoute et retire les entités invitées selon la liste saisie.
     *
     * @param int[] $clientIds
     */
    private function setParticipants(Campaign $campaign, array $clientIds): void
    {
        $clients = $this->findClients($clientIds);
        $kept = [];
        foreach ($campaign->getParticipants()->toArray() as $participant) {
            if (\in_array($participant->getClient()->getId(), $clientIds, true)) {
                $kept[] = $participant->getClient()->getId();
            } else {
                $campaign->removeParticipant($participant);
            }
        }
        foreach ($clients as $client) {
            if (!\in_array($client->getId(), $kept, true)) {
                (new CampaignParticipant($campaign, $client))->setCreator($this->connectedUser->getEmail());
            }
        }
    }

    /**
     * @param int[] $clientIds
     *
     * @return Client[]
     */
    private function findClients(array $clientIds): array
    {
        if (\count($clientIds) !== \count(array_unique($clientIds))) {
            throw new Exception('Une même entité ne peut être invitée qu\'une seule fois.', 412);
        }

        $clients = empty($clientIds) ? [] : $this->clientTable->findByIds($clientIds);
        if (\count($clients) !== \count($clientIds)) {
            throw new Exception('Une des entités choisies n\'existe pas.', 412);
        }

        return $clients;
    }

    /**
     * Filtre des modèles choisissables : mêmes règles que validateModel().
     */
    private function withSelectableModelsFilter(FormattedInputParams $params): FormattedInputParams
    {
        $params->setFilterFor('status', ['value' => Model::STATUS_ACTIVE])
            ->setFilterFor('isGeneric', ['value' => 0])
            ->setFilterFor('anr.id', ['value' => 0, 'operator' => Comparison::GT]);

        return $params;
    }

    /**
     * Date AAAA-MM-JJ à minuit.
     */
    private function toDate(string $value): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    }

    /**
     * Données d'une campagne renvoyées par l'API.
     */
    private function getPreparedCampaignData(Campaign $campaign): array
    {
        /** @var Model|null $model */
        $model = $this->modelTable->findById($campaign->getModelId(), false);

        return [
            'id' => $campaign->getId(),
            'label' => $campaign->getLabel(),
            'description' => $campaign->getDescription(),
            'status' => $campaign->getStatus(),
            'model' => [
                'id' => $campaign->getModelId(),
                'label' => $model?->getLabel($this->connectedUser->getLanguage()) ?? '',
            ],
            'startDate' => $campaign->getStartDate()->format('Y-m-d'),
            'endDate' => $campaign->getEndDate()->format('Y-m-d'),
            'isSignatureRequired' => $campaign->isSignatureRequired(),
            'publishedAt' => $campaign->getPublishedAt()?->format(DateTimeInterface::ATOM),
            'closedAt' => $campaign->getClosedAt()?->format(DateTimeInterface::ATOM),
            'participants' => array_map(static fn (CampaignParticipant $participant) => [
                'id' => $participant->getId(),
                'status' => $participant->getStatus(),
                'client' => [
                    'id' => $participant->getClient()->getId(),
                    'name' => $participant->getClient()->getName(),
                ],
            ], $campaign->getParticipants()->toArray()),
            'creator' => $campaign->getCreator(),
        ];
    }
}
