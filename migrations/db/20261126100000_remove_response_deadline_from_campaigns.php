<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Une campagne n'a plus que deux dates : les entités démarrent au début et sont en retard sans rapport à la fin.
 */
class RemoveResponseDeadlineFromCampaigns extends AbstractMigration
{
    public function up(): void
    {
        $this->table('campaigns')->removeColumn('response_deadline')->update();
    }

    public function down(): void
    {
        $this->table('campaigns')
            ->addColumn('response_deadline', 'date', ['null' => true, 'after' => 'start_date'])
            ->update();
        $this->execute('UPDATE campaigns SET response_deadline = start_date');
        $this->table('campaigns')->changeColumn('response_deadline', 'date', ['null' => false])->update();
    }
}
