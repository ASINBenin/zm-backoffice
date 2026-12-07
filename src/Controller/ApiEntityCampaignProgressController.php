<?php declare(strict_types=1);

namespace Monarc\BackOffice\Controller;

use Monarc\BackOffice\Entity\Client;
use Monarc\BackOffice\Service\EntityCampaignService;
use Monarc\BackOffice\Validator\InputValidator\Campaign\PostCampaignProgressInputValidator;
use Monarc\Core\Controller\Handler\AbstractRestfulControllerRequestHandler;
use Monarc\Core\Controller\Handler\ControllerRequestResponseHandlerTrait;

/**
 * Avancement de l'analyse de campagne de l'entité qui appelle (identifiée par son jeton).
 */
class ApiEntityCampaignProgressController extends AbstractRestfulControllerRequestHandler
{
    use ControllerRequestResponseHandlerTrait;

    public function __construct(
        private EntityCampaignService $entityCampaignService,
        private PostCampaignProgressInputValidator $postCampaignProgressInputValidator
    ) {
    }

    public function create($data)
    {
        /** @var Client $client */
        $client = $this->getRequest()->getAttribute('client');
        $this->validatePostParams($this->postCampaignProgressInputValidator, $data);

        $this->entityCampaignService->reportProgress(
            $client,
            (int)$this->params()->fromRoute('campaignId'),
            $this->postCampaignProgressInputValidator->getValidData()
        );

        return $this->getSuccessfulJsonResponse();
    }
}
