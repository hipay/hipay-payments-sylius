<?php

/*
 * HiPay payment integration for Sylius
 *
 * (c) Hipay
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace HiPay\SyliusHiPayPlugin\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Align the plugin tables with their Doctrine mapping (HIPASYLU005-7).
 *
 * PostgreSQL: Sylius generates ids from a "<table>_id_seq" sequence, but the
 * earlier migrations created auto increment columns: SERIAL (a nextval default)
 * with DBAL 3, IDENTITY with DBAL 4. The column state is read at runtime so the
 * same migration fixes both, then plain integer columns are left with their
 * sequence, as doctrine:schema:validate expects.
 *
 * All platforms: hipay_saved_card.authorized defaults to false, like the mapping.
 */
final class Version20261124100000 extends AbstractMigration
{
    private const ID_TABLES = [
        'hipay_account',
        'hipay_oney_category',
        'hipay_oney_shipping_method',
        'hipay_pending_notification',
        'hipay_saved_card',
        'hipay_transaction',
    ];

    public function getDescription(): string
    {
        return 'Use sequences for the HiPay table ids on PostgreSQL and default hipay_saved_card.authorized to false';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf(
            !$this->platform instanceof PostgreSQLPlatform && !$this->platform instanceof AbstractMySQLPlatform,
            'Only PostgreSQL, MySQL and MariaDB are supported.',
        );

        if ($this->platform instanceof PostgreSQLPlatform) {
            foreach (self::ID_TABLES as $table) {
                $this->useSequenceForId($table);
            }
        }

        $this->addSql('ALTER TABLE hipay_saved_card ALTER authorized SET DEFAULT false');
    }

    public function down(Schema $schema): void
    {
        // The sequences work with every Sylius version, so only the default is reverted.
        $this->addSql('ALTER TABLE hipay_saved_card ALTER authorized SET DEFAULT true');
    }

    private function useSequenceForId(string $table): void
    {
        // Resolved through the search_path, like the unqualified names Sylius uses.
        /** @var array{attidentity: string, column_default: ?string, sequence: ?string}|false $column */
        $column = $this->connection->fetchAssociative(
            "SELECT a.attidentity, pg_get_expr(d.adbin, d.adrelid) AS column_default, pg_get_serial_sequence(:table, 'id') AS sequence
             FROM pg_attribute a
             LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
             WHERE a.attrelid = to_regclass(:table) AND a.attname = 'id'",
            ['table' => $table],
        );
        $this->warnIf(false === $column, sprintf('Table %s not found in the search_path, its id is left unchanged.', $table));
        if (false === $column) {
            return;
        }

        if ('' !== $column['attidentity']) {
            // Dropping the identity drops its sequence too, so read the last id it handed out first.
            $lastId = null === $column['sequence'] ? false : $this->connection->fetchOne(sprintf(
                'SELECT CASE WHEN is_called THEN last_value ELSE last_value - 1 END FROM %s',
                $column['sequence'],
            ));
            $lastId = is_numeric($lastId) ? (int) $lastId : 0;

            $this->addSql(sprintf('ALTER TABLE %s ALTER id DROP IDENTITY', $table));
            // IF NOT EXISTS: a sequence left over by an earlier rollback is reused and reset below.
            $this->addSql(sprintf('CREATE SEQUENCE IF NOT EXISTS %s_id_seq INCREMENT BY 1 MINVALUE 1 START 1', $table));
            $this->addSql(sprintf('ALTER SEQUENCE %1$s_id_seq OWNED BY %1$s.id', $table));
            // Restart after both the last id handed out and the current max, so deleted ids are never reused.
            $this->addSql(sprintf(
                "SELECT setval('%1\$s_id_seq', GREATEST(%2\$d, COALESCE((SELECT MAX(id) FROM %1\$s), 0)) + 1, false)",
                $table,
                $lastId,
            ));

            return;
        }

        if (null !== $column['column_default']) {
            // SERIAL: the sequence already exists, is owned by the column and keeps its value, only the default goes.
            $this->addSql(sprintf('ALTER TABLE %s ALTER id DROP DEFAULT', $table));
        }
    }
}
