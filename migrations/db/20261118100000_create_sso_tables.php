<?php declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

// Tables du SSO (moteur zm-core) pour les utilisateurs du BO, même schéma que dans le FO
class CreateSsoTables extends AbstractMigration
{
    public function change(): void
    {
        $this->table('providers')
            ->addColumn('code', 'string', ['limit' => 50])
            ->addColumn('name', 'string', ['limit' => 100])
            ->addColumn('is_active', 'boolean', ['default' => true])
            ->addColumn('creator', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('updater', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true])
            ->addIndex(['code'], ['unique' => true])
            ->create();

        $this->table('identities')
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('provider_id', 'integer', ['signed' => false])
            ->addColumn('provider_identifier', 'string', ['limit' => 100])
            ->addColumn('sub', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('extra_data', 'text', ['null' => true])
            ->addColumn('creator', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('updater', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['null' => true])
            ->addIndex(['provider_id', 'provider_identifier'], ['unique' => true, 'name' => 'uk_provider_identifier'])
            ->addIndex(['user_id', 'provider_id'], ['unique' => true, 'name' => 'uniq_user_provider'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('provider_id', 'providers', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE'])
            ->create();

        $this->table('sso_sessions')
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('provider_id', 'integer', ['signed' => false])
            ->addColumn('access_token_encrypted', 'text')
            ->addColumn('refresh_token_encrypted', 'text', ['null' => true])
            ->addColumn('id_token_encrypted', 'text', ['null' => true])
            ->addColumn('token_type', 'string', ['limit' => 50, 'default' => 'Bearer'])
            ->addColumn('scope', 'text', ['null' => true])
            ->addColumn('expires_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'], ['name' => 'idx_sso_user'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('provider_id', 'providers', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }
}
