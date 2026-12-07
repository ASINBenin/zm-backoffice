<?php declare(strict_types=1);

namespace Monarc\BackOffice\Service;

use Monarc\BackOffice\Entity\Campaign;
use Monarc\BackOffice\Entity\Client;
use Monarc\BackOffice\Table\CampaignTable;
use Monarc\BackOffice\Table\ClientApiTokenTable;
use Monarc\BackOffice\Table\ClientTable;
use Monarc\Core\Entity\User;
use Monarc\Core\Entity\UserRole;
use Monarc\Core\Exception\Exception;
use Monarc\Core\Service\ConfigService;
use Monarc\Core\Service\ConnectedUserService;

/**
 * Ouverture de l'analyse de campagne d'une entité dans son FO par un lien signé : HMAC-SHA256 avec l'empreinte du
 * jeton de l'entité, valable une minute et utilisable une seule fois.
 */
class CampaignAnalysisLinkService
{
    private const LINK_TTL_SECONDS = 60;

    private User $connectedUser;

    public function __construct(
        private CampaignTable $campaignTable,
        private ClientTable $clientTable,
        private ClientApiTokenTable $clientApiTokenTable,
        private ConfigService $configService,
        ConnectedUserService $connectedUserService
    ) {
        $this->connectedUser = $connectedUserService->getConnectedUser();
    }

    /**
     * Adresse qui ouvre l'analyse de la campagne dans le FO de l'entité, au nom de l'administrateur de campagne.
     */
    public function getOpeningUrl(int $campaignId, int $clientId): string
    {
        if (!$this->connectedUser->isActive() || !$this->connectedUser->hasRole(UserRole::CAMP_ADMIN)) {
            throw new Exception('Seul un administrateur de campagne peut ouvrir les analyses des entités.', 412);
        }

        /** @var Campaign|null $campaign */
        $campaign = $this->campaignTable->findById($campaignId, false);
        /** @var Client|null $client */
        $client = $this->clientTable->findById($clientId, false);
        if ($campaign === null
            || $campaign->isDraft()
            || $client === null
            || !$campaign->getParticipantOf($client)?->isParticipating()
        ) {
            throw new Exception('L\'analyse de cette entité n\'existe pas encore.', 412);
        }

        $entitiesHost = (string)$this->configService->getConfigOption('entitiesPublicHost', '');
        $apiToken = $this->clientApiTokenTable->findOneByClient($client);
        if ($entitiesHost === '' || $apiToken === null) {
            throw new Exception('Le MONARC de cette entité n\'est pas relié au BO.', 412);
        }

        $payload = $this->base64UrlEncode((string)json_encode([
            'email' => $this->connectedUser->getEmail(),
            'campaignId' => $campaign->getId(),
            'exp' => time() + self::LINK_TTL_SECONDS,
            'nonce' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $payload, $apiToken->getTokenHash(), true));

        return rtrim($entitiesHost, '/') . '/' . rawurlencode($client->getProxyAlias())
            . '/auth/reviewer?link=' . $payload . '.' . $signature;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
