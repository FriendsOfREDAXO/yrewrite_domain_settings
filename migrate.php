<?php

/**
 * Brings the storage table to the 2.4.0 layout: one row per domain *and*
 * language instead of one row per domain.
 *
 * Included from both install.php and update.php, so it has to be idempotent -
 * and it has to stay free of this addon's own classes: during an update the
 * installer runs update.php out of the freshly downloaded directory while the
 * old files are still the ones registered with the autoloader
 * (install/lib/package/package_update.php), so nothing under lib/ can be
 * relied on here.
 *
 * Existing rows keep their id. Project code out there joins other tables on
 * it - renumbering would quietly break those references.
 */

$table = rex::getTable('yrewrite_domain_settings');
$sql = rex_sql::factory();

$tableExisted = [] !== $sql->getArray('SHOW TABLES LIKE ' . $sql->escape($table));
$columns = $tableExisted ? array_column(rex_sql::showColumns($table), 'name') : [];
$hadClangColumn = in_array('clang_id', $columns, true);

// A column named clang_id that the addon did not create means someone else's
// data is in there. Guessing would be worse than stopping.
if ($hadClangColumn) {
    $foreignField = $sql->getArray(
        'SELECT id FROM ' . rex::getTable('yform_field') . ' WHERE table_name = :table AND name = :name',
        ['table' => $table, 'name' => 'clang_id'],
    );

    if ([] !== $foreignField) {
        throw new rex_functional_exception(
            'Die Tabelle ' . $table . ' hat bereits ein YForm-Feld "clang_id". '
            . 'Das Update braucht diesen Spaltennamen für die Sprachzuordnung. '
            . 'Bitte das Feld vorher umbenennen und das Update erneut starten.',
        );
    }
}

// Before anything is changed: whoever has to decide which row wins needs the
// domain field in the table manager, and that one is removed below. Cast
// because domain_id was a text column in 2.3.0.
if (in_array('domain_id', $columns, true)) {
    $clangColumn = $hadClangColumn ? 'clang_id' : '0';
    $duplicates = $sql->getArray(
        'SELECT CAST(domain_id AS UNSIGNED) AS ds_domain, ' . $clangColumn . ' AS ds_clang, COUNT(*) AS ds_amount'
        . ' FROM ' . $sql->escapeIdentifier($table) . ' GROUP BY ds_domain, ds_clang HAVING ds_amount > 1',
    );

    if ([] !== $duplicates) {
        $pairs = [];
        foreach ($duplicates as $row) {
            $pairs[] = 'Domain ' . $row['ds_domain']
                . ($hadClangColumn ? '/Sprache ' . $row['ds_clang'] : '')
                . ' (' . $row['ds_amount'] . 'x)';
        }

        throw new rex_functional_exception(
            'In ' . $table . ' gibt es mehrere Datensätze für dieselbe Domain: '
            . implode(', ', $pairs) . '. Ab 2.4.0 ist je Domain und Sprache genau ein '
            . 'Datensatz vorgesehen. Bitte die überzähligen Datensätze entfernen und '
            . 'das Update erneut starten.',
        );
    }
}

// The domain is chosen by the addon's own page from here on, not inside the
// form, so its field definition goes. The column stays: YForm never drops a
// column when a field is removed. This also takes the `unique` validator on
// domain_id with it - it matches by name - which is what has to happen,
// because it would reject the second language of a domain.
if (null !== rex_yform_manager_table::get($table)) {
    rex_yform_manager_table_api::removeTablefield($table, 'domain_id');
}

$definition = rex_sql_table::get($table)
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('domain_id', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(10) unsigned', false, '0'));

$definition->ensure();

// Rows written before the update go to the language their domain is read in:
// the start language, or where the domain does not serve that one, its own.
// The same order DomainSettings::getFallbackClangId() reads in.
$startClangId = rex_clang::getStartId();
$configuredFallback = rex_config::get('yrewrite_domain_settings', 'fallback_clang_id');
$fallbackClangId = is_numeric($configuredFallback) && rex_clang::exists((int) $configuredFallback)
    ? (int) $configuredFallback
    : $startClangId;

$ownClangIds = [];
$domainTable = rex::getTable('yrewrite_domain');
$domainRows = [] === $sql->getArray('SHOW TABLES LIKE ' . $sql->escape($domainTable))
    ? []
    : $sql->getArray('SELECT id, clangs, clang_start FROM ' . $domainTable);

foreach ($domainRows as $domainRow) {
    $served = array_values(array_filter(
        array_map('intval', explode(',', (string) $domainRow['clangs'])),
        rex_clang::exists(...),
    ));

    if ([] === $served || in_array($startClangId, $served, true)) {
        continue;
    }

    $ownStart = (int) $domainRow['clang_start'];
    $ownClangIds[(int) $domainRow['id']] = match (true) {
        in_array($fallbackClangId, $served, true) => $fallbackClangId,
        in_array($ownStart, $served, true) => $ownStart,
        default => $served[0],
    };
}

if ($tableExisted && !$hadClangColumn) {
    foreach ($ownClangIds as $domainId => $clangId) {
        $sql->setQuery(
            'UPDATE ' . $table . ' SET clang_id = :clang WHERE clang_id = 0 AND domain_id = :domain',
            ['clang' => $clangId, 'domain' => $domainId],
        );
    }

    $sql->setQuery(
        'UPDATE ' . $table . ' SET clang_id = :clang WHERE clang_id = 0',
        ['clang' => $startClangId],
    );
} elseif ($hadClangColumn && true !== rex_config::get('yrewrite_domain_settings', 'clang_assignment_repaired')) {
    // Earlier versions put every row on the start language, where a domain
    // that does not serve it never reads. Once only: later on a row in such a
    // language means someone changed the languages of the domain.
    $columnDefaults = array_column(rex_sql::showColumns($table), 'default', 'name');

    // Merely opening the page used to create a row of column defaults.
    $hasContent = static function (array $row) use ($columnDefaults): bool {
        foreach ($row as $column => $value) {
            if (!in_array($column, ['id', 'domain_id', 'clang_id'], true)
                && null !== $value
                && '' !== $value
                && (string) $value !== (string) ($columnDefaults[$column] ?? '')
            ) {
                return true;
            }
        }

        return false;
    };

    foreach ($ownClangIds as $domainId => $clangId) {
        $select = 'SELECT * FROM ' . $table . ' WHERE domain_id = :domain AND clang_id = :clang';
        $source = $sql->getArray($select, ['domain' => $domainId, 'clang' => $startClangId]);
        $target = $sql->getArray($select, ['domain' => $domainId, 'clang' => $clangId]);

        if ([] === $source) {
            continue;
        }

        // A row without content gives way, one with content always stays. The
        // old values are kept as well and can be copied on the migration page.
        if ($hasContent($target[0] ?? [])) {
            if ($hasContent($source[0])) {
                rex_logger::factory()->warning(
                    'yrewrite_domain_settings: domain {domain} has values in language {old}, which it does not serve,'
                    . ' and in language {new}. Both were kept, only language {new} is read. Copy the old values on'
                    . ' the migration page if they are still needed.',
                    ['domain' => $domainId, 'old' => $startClangId, 'new' => $clangId],
                );
            }

            continue;
        }

        $sql->transactional(static function () use ($sql, $table, $domainId, $clangId, $startClangId): void {
            $sql->setQuery(
                'DELETE FROM ' . $table . ' WHERE domain_id = :domain AND clang_id = :clang',
                ['domain' => $domainId, 'clang' => $clangId],
            );
            $sql->setQuery(
                'UPDATE ' . $table . ' SET clang_id = :clang WHERE domain_id = :domain AND clang_id = :start',
                ['clang' => $clangId, 'domain' => $domainId, 'start' => $startClangId],
            );
        });
    }
}

rex_config::set('yrewrite_domain_settings', 'clang_assignment_repaired', true);

rex_sql_table::get($table)
    ->ensureIndex(new rex_sql_index('domain_clang', ['domain_id', 'clang_id'], rex_sql_index::UNIQUE))
    ->ensure();

// Registered with the YForm table manager so fields can be added there.
// Hidden from the table list: values are edited on this addon's own page,
// which knows about domains, languages and the fallback - the raw data view
// does not and would show one row per language without any context.
$registration = [
    'table_name' => $table,
    'hidden' => 1,
    'schema_overwrite' => 0,
    'export' => 0,
    'import' => 0,
    'search' => 0,
    'mass_deletion' => 0,
    'mass_edit' => 0,
    'history' => 0,
];

// The name has to be passed every time, even when it is not meant to change:
// setTable() falls back to the table name whenever the key is absent, in the
// update branch as well (yform/lib/manager/table/api.php). Leaving it out once
// turned "Domaineinstellungen" into "rex_yrewrite_domain_settings".
$existing = rex_yform_manager_table::get($table);
$currentName = null === $existing ? '' : (string) $existing->getName();

if ('' !== $currentName && $currentName !== $table) {
    // Whatever this installation calls its table, it keeps calling it that.
    $registration['name'] = $currentName;
} else {
    // First registration. The language files of the *new* version are only
    // loaded when this runs from install.php; during an update the old ones
    // are still active, hence the literal fallback.
    $registration['name'] = rex_i18n::hasMsg('domain_settings_table')
        ? rex_i18n::msg('domain_settings_table')
        : 'Domaineinstellungen';
    $registration['description'] = rex_i18n::hasMsg('domain_settings_table_description')
        ? rex_i18n::msg('domain_settings_table_description')
        : '';
}

// setTable() clears YForm's table cache itself.
rex_yform_manager_table_api::setTable($registration);

// The value cache still holds the pre-update shape.
rex_file::delete(rex_path::addonCache('yrewrite_domain_settings', 'values.json'));
