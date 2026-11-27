<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Première ouverture d'une version de rapport au BO : tant qu'elle est vide, la ligne reste en surbrillance.
 */
class AddOpenedAtToEntitySubmissions extends AbstractMigration
{
    public function up(): void
    {
        $this->table('entity_submissions')
            ->addColumn('opened_at', 'datetime', ['null' => true, 'after' => 'is_signed'])
            ->update();
        // Une version déjà appréciée a forcément été ouverte
        $this->execute('UPDATE entity_submissions SET opened_at = appreciated_at WHERE appreciated_at IS NOT NULL');
    }

    public function down(): void
    {
        $this->table('entity_submissions')->removeColumn('opened_at')->update();
    }
}
