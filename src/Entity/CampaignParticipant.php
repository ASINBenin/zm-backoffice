<?php declare(strict_types=1);

namespace Monarc\BackOffice\Entity;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\Mapping as ORM;
use Monarc\Core\Entity\Traits\CreateEntityTrait;
use Monarc\Core\Entity\Traits\UpdateEntityTrait;

/**
 * Entité (client) invitée à une campagne.
 *
 * @ORM\Table(name="campaign_participants", uniqueConstraints={
 *     @ORM\UniqueConstraint(name="uniq_campaign_client", columns={"campaign_id", "client_id"})
 * })
 * @ORM\Entity
 * @ORM\HasLifecycleCallbacks()
 */
class CampaignParticipant
{
    use CreateEntityTrait;
    use UpdateEntityTrait;

    public const STATUS_INVITED = 'invited';
    public const STATUS_PARTICIPATING = 'participating';

    /**
     * @ORM\Column(name="id", type="integer", nullable=false)
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    protected ?int $id = null;

    /**
     * @ORM\ManyToOne(targetEntity="Campaign", inversedBy="participants")
     * @ORM\JoinColumn(name="campaign_id", referencedColumnName="id", nullable=false)
     */
    protected Campaign $campaign;

    /**
     * @ORM\ManyToOne(targetEntity="Client")
     * @ORM\JoinColumn(name="client_id", referencedColumnName="id", nullable=false)
     */
    protected Client $client;

    /**
     * @ORM\Column(name="status", type="string", length=20)
     */
    protected string $status = self::STATUS_INVITED;

    /**
     * Avancement remonté par le FO de l'entité ; null tant qu'il n'a rien remonté.
     *
     * @ORM\Column(name="risks_count", type="integer", nullable=true)
     */
    protected ?int $risksCount = null;

    /**
     * @ORM\Column(name="evaluated_risks_count", type="integer", nullable=true)
     */
    protected ?int $evaluatedRisksCount = null;

    /**
     * @ORM\Column(name="analysis_created_at", type="datetime_immutable", nullable=true)
     */
    protected ?DateTimeImmutable $analysisCreatedAt = null;

    /**
     * @ORM\Column(name="last_activity_at", type="datetime_immutable", nullable=true)
     */
    protected ?DateTimeImmutable $lastActivityAt = null;

    /**
     * @ORM\Column(name="progress_reported_at", type="datetime_immutable", nullable=true)
     */
    protected ?DateTimeImmutable $progressReportedAt = null;

    public function __construct(Campaign $campaign, Client $client)
    {
        $this->campaign = $campaign;
        $this->client = $client;
        $campaign->addParticipant($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isParticipating(): bool
    {
        return $this->status === self::STATUS_PARTICIPATING;
    }

    public function participate(): self
    {
        $this->status = self::STATUS_PARTICIPATING;

        return $this;
    }

    public function setProgress(
        int $risksCount,
        int $evaluatedRisksCount,
        DateTimeImmutable $analysisCreatedAt,
        ?DateTimeImmutable $lastActivityAt
    ): self {
        $this->risksCount = $risksCount;
        $this->evaluatedRisksCount = $evaluatedRisksCount;
        $this->analysisCreatedAt = $analysisCreatedAt;
        $this->lastActivityAt = $lastActivityAt;
        $this->progressReportedAt = new DateTimeImmutable();

        return $this;
    }

    /**
     * @return array{risksCount: int, evaluatedRisksCount: int, analysisCreatedAt: string, lastActivityAt: ?string,
     *     reportedAt: string}|null
     */
    public function getProgress(): ?array
    {
        if ($this->progressReportedAt === null) {
            return null;
        }

        return [
            'risksCount' => $this->risksCount,
            'evaluatedRisksCount' => $this->evaluatedRisksCount,
            'analysisCreatedAt' => $this->analysisCreatedAt->format(DateTimeInterface::ATOM),
            'lastActivityAt' => $this->lastActivityAt?->format(DateTimeInterface::ATOM),
            'reportedAt' => $this->progressReportedAt->format(DateTimeInterface::ATOM),
        ];
    }
}
