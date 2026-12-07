<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Avancement de l'analyse remonté par le FO de l'entité : des chiffres seulement, aucune donnée de l'analyse.
 */
class AddProgressToCampaignParticipants extends AbstractMigration
{
    public function change(): void
    {
        $this->table('campaign_participants')
            ->addColumn('risks_count', 'integer', ['null' => true, 'signed' => false, 'after' => 'status'])
            ->addColumn('evaluated_risks_count', 'integer', ['null' => true, 'signed' => false, 'after' => 'risks_count'])
            ->addColumn('analysis_created_at', 'datetime', ['null' => true, 'after' => 'evaluated_risks_count'])
            ->addColumn('last_activity_at', 'datetime', ['null' => true, 'after' => 'analysis_created_at'])
            ->addColumn('progress_reported_at', 'datetime', ['null' => true, 'after' => 'last_activity_at'])
            ->update();
    }
}
