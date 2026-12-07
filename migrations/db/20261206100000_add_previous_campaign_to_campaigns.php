<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Campagne dont les entités reprennent leur analyse (année N pour l'année N+1).
 */
class AddPreviousCampaignToCampaigns extends AbstractMigration
{
    public function change(): void
    {
        $this->table('campaigns')
            ->addColumn('previous_campaign_id', 'integer', ['null' => true, 'signed' => false, 'after' => 'model_id'])
            ->addForeignKey('previous_campaign_id', 'campaigns', 'id', ['delete' => 'SET_NULL', 'update' => 'RESTRICT'])
            ->update();
    }
}
