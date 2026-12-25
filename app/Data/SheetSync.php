<?php

namespace App\Data;

use App\Models\ActivityLog;
use App\Models\DataSource;

/** Reads a Google Sheet again with the column matches it was set up with. */
class SheetSync
{
    /** @return array{added: int, updated: int, skipped: int} */
    public static function run(DataSource $source): array
    {
        try {
            if ($source->pageType->trashed()) {
                throw new DataException('Its page type was archived.');
            }
            $table = CsvTable::parse(GoogleSheet::fetch($source->sheet_id, $source->sheet_gid));
            if ($errors = RowImporter::mappingErrors($source->pageType->definition(), $source->mapping, $table->columns)) {
                throw new DataException('The columns changed: '.reset($errors).' Open the source and match the columns again.');
            }
            $result = RowImporter::import($source->pageType, $table, $source->mapping, $source);
        } catch (DataException $e) {
            $source->forceFill(['last_error' => $e->getMessage()])->save();
            throw $e;
        }
        $source->forceFill(['last_result' => $result, 'last_error' => null, 'synced_at' => now()])->save();
        // A daily sync that found nothing new is not worth a line.
        if (auth()->check() || $result['added'] || $result['updated']) {
            ActivityLog::record('data.synced', "Synced {$source->name}: {$result['added']} added, {$result['updated']} updated");
        }

        return $result;
    }
}
