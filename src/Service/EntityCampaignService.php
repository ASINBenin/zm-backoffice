<?php declare(strict_types=1);

namespace Monarc\BackOffice\Service;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Monarc\BackOffice\Entity\Campaign;
use Monarc\BackOffice\Entity\Client;
use Monarc\BackOffice\Table\CampaignTable;
use Monarc\Core\Entity\User;
use Monarc\Core\Entity\UserRole;
use Monarc\Core\Exception\Exception;
use Monarc\Core\Table\UserTable;

/**
 * Campagnes vues par une entité, qui s'identifie par son jeton : il n'y a aucun utilisateur connecté.
 */
class EntityCampaignService
{
    public function __construct(
        private CampaignTable $campaignTable,
        private CampaignNotificationService $campaignNotificationService,
        private UserTable $userTable
    ) {
    }

    /**
     * Campagnes de l'entité, visibles dès leur publication ; $since (ISO 8601) ne garde que celles modifiées depuis.
     * serverTime est la valeur à renvoyer en $since à la synchronisation suivante. campaignManagers est toujours
     * complet : le FO aligne sur cette liste les accès à toutes ses analyses de campagne.
     */
    public function getCampaigns(Client $client, ?string $since): array
    {
        $campaigns = [];
        foreach ($this->campaignTable->findVisibleToClient($client, $this->parseSince($since)) as $campaign) {
            $campaigns[] = $this->getPreparedCampaignData($campaign, $client);
        }

        return [
            'campaigns' => $campaigns,
            'campaignManagers' => $this->getCampaignManagers(),
            'serverTime' => (new DateTime())->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * Le FO de l'entité a ouvert la campagne (son analyse est créée), à partir du début et jusqu'à la clôture.
     * Répétable sans effet.
     *
     * @return array{participation: array{status: string}}
     */
    public function participate(Client $client, int $campaignId): array
    {
        /** @var Campaign|null $campaign */
        $campaign = $this->campaignTable->findById($campaignId, false);
        $participant = $campaign?->getParticipantOf($client);
        if ($participant === null || !$campaign->isPublished()) {
            throw new Exception('Cette campagne n\'existe pas pour cette entité.', 412);
        }

        if (!$participant->isParticipating()) {
            if (new DateTimeImmutable('today') < $campaign->getStartDate()) {
                throw new Exception('La campagne n\'a pas encore commencé.', 412);
            }
            $participant->participate()->setUpdater($client->getProxyAlias());
            $this->campaignTable->save($campaign);
            $this->campaignNotificationService->notifyParticipation($campaign, $client);
        }

        return ['participation' => ['status' => $participant->getStatus()]];
    }

    /**
     * Avancement de l'analyse de campagne de l'entité, remonté par son FO tant que la campagne est ouverte.
     *
     * @param array{risksCount: int, evaluatedRisksCount: int, analysisCreatedAt: string, lastActivityAt: ?string} $data
     */
    public function reportProgress(Client $client, int $campaignId, array $data): void
    {
        /** @var Campaign|null $campaign */
        $campaign = $this->campaignTable->findById($campaignId, false);
        $participant = $campaign?->getParticipantOf($client);
        if ($participant === null || !$campaign->isPublished()) {
            throw new Exception('Cette campagne n\'est pas ouverte pour cette entité.', 412);
        }
        if ($data['evaluatedRisksCount'] > $data['risksCount']) {
            throw new Exception('Le nombre de risques évalués dépasse le nombre de risques.', 412);
        }

        $participant->setProgress(
            $data['risksCount'],
            $data['evaluatedRisksCount'],
            $this->toServerTime($data['analysisCreatedAt']),
            empty($data['lastActivityAt']) ? null : $this->toServerTime($data['lastActivityAt'])
        );
        $this->campaignTable->save($campaign);
    }

    // Les dates sont enregistrées en base dans le fuseau du serveur
    private function toServerTime(string $atomDate): DateTimeImmutable
    {
        return (new DateTimeImmutable($atomDate))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    private function parseSince(?string $since): ?DateTime
    {
        if ($since === null || $since === '') {
            return null;
        }

        $date = DateTime::createFromFormat(DateTimeInterface::ATOM, $since);
        if ($date === false) {
            throw new Exception('La date de synchronisation doit être au format ISO 8601.', 412);
        }

        // Les dates sont enregistrées en base dans le fuseau du serveur
        return $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * Données d'une campagne renvoyées à l'entité : ni les autres entités invitées, ni le modèle.
     */
    private function getPreparedCampaignData(Campaign $campaign, Client $client): array
    {
        return [
            'id' => $campaign->getId(),
            'label' => $campaign->getLabel(),
            'description' => $campaign->getDescription(),
            'modelId' => $campaign->getModelId(),
            // Le FO de l'entité reprend son analyse de cette campagne, s'il en a une
            'previousCampaignId' => $campaign->getPreviousCampaign()?->getId(),
            'status' => $campaign->getStatus(),
            'startDate' => $campaign->getStartDate()->format('Y-m-d'),
            'endDate' => $campaign->getEndDate()->format('Y-m-d'),
            'isSignatureRequired' => $campaign->isSignatureRequired(),
            'publishedAt' => $campaign->getPublishedAt()?->format(DateTimeInterface::ATOM),
            'closedAt' => $campaign->getClosedAt()?->format(DateTimeInterface::ATOM),
            'participation' => ['status' => $campaign->getParticipantOf($client)->getStatus()],
        ];
    }

    /**
     * Administrateurs de campagne actifs : ils ouvrent les analyses depuis le BO, sans mot de passe dans le FO.
     * Un compte désactivé ou qui a perdu le rôle n'y figure plus.
     */
    private function getCampaignManagers(): array
    {
        return array_map(static fn (User $user) => [
            'email' => $user->getEmail(),
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
        ], $this->userTable->findActiveByRole(UserRole::CAMP_ADMIN));
    }
}
