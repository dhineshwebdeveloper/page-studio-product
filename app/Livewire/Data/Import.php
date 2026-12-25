<?php

namespace App\Livewire\Data;

use App\Data\CsvTable;
use App\Data\DataException;
use App\Data\GoogleSheet;
use App\Data\RowImporter;
use App\Models\ActivityLog;
use App\Models\DataSource;
use App\Models\PageType;
use App\PageTypes\PageTypeSchema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Bring in rows: pick a sheet or file, match its columns to the page type's fields, import. */
class Import extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?string $sourceId = null;

    public string $typeId = '';

    public string $kind = 'sheet';

    public string $link = '';

    public $file = null;

    /** @var list<string> */
    #[Locked]
    public array $columns = [];

    /** @var array<string, string> first row, to show what each column holds */
    #[Locked]
    public array $sample = [];

    #[Locked]
    public int $rowCount = 0;

    /** @var array<string, string> field key => column */
    public array $mapping = [];

    #[Locked]
    public ?array $result = null;

    public function mount(?DataSource $source = null): void
    {
        $this->authorize('pages.edit');
        if ($source?->exists) {
            $source->load('pageType');
            abort_if($source->pageType->trashed(), 404);
            $this->sourceId = $source->public_id;
            $this->typeId = $source->pageType->public_id;
            $this->kind = $source->kind;
            $this->mapping = $source->mapping;
            if ($source->isSheet()) {
                $this->link = "https://docs.google.com/spreadsheets/d/{$source->sheet_id}/edit".($source->sheet_gid !== null ? "#gid={$source->sheet_gid}" : '');
            }

            return;
        }
        $this->typeId = PageType::orderByRaw("status = 'active' desc")->orderBy('name')->value('public_id') ?? '';
    }

    #[Computed]
    public function type(): ?PageType
    {
        return $this->typeId === '' ? null : PageType::where('public_id', $this->typeId)->first();
    }

    public function updated(string $name): void
    {
        // Another file, sheet or page type: the columns must be read again.
        if (in_array($name, ['typeId', 'kind', 'link', 'file'], true)) {
            $this->reset('columns', 'sample', 'rowCount', 'result');
            $this->resetErrorBag();
        }
    }

    /** A file with the right columns and one row of the examples, to fill in. */
    public function example()
    {
        $this->authorize('pages.edit');
        abort_unless($this->type, 404);
        $fields = $this->type->definition()['fields'];

        return response()->streamDownload(function () use ($fields) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads other letters right with this mark.
            fputcsv($out, array_column($fields, 'label'), escape: '');
            fputcsv($out, array_map(fn ($f) => is_array($f['example']) ? implode(' | ', $f['example']) : preg_replace('/\s*\R\s*/', ' | ', trim((string) $f['example'])), $fields), escape: '');
            fclose($out);
        }, str($this->type->name)->slug().'-example.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Step 1: read the columns and guess the matches. */
    public function read(): void
    {
        $this->authorize('pages.edit');
        $table = $this->table();
        if (! $table) {
            return;
        }
        $this->columns = $table->columns;
        $this->sample = array_map(fn ($v) => mb_substr($v, 0, 160), $table->rows[0]['cells']);
        $this->rowCount = count($table->rows);
        $this->result = null;

        $guess = RowImporter::guess($this->type->definition()['fields'], $table->columns);
        foreach ($guess as $field => $column) {
            $kept = $this->mapping[$field] ?? '';
            $guess[$field] = in_array($kept, $table->columns, true) ? $kept : $column;
        }
        $this->mapping = $guess;
    }

    /** Step 2: bring the rows in. */
    public function import(): void
    {
        $this->authorize('pages.edit');
        $table = $this->table();
        if (! $table) {
            return;
        }
        $definition = $this->type->definition();
        $mapping = array_map('strval', array_intersect_key($this->mapping, array_flip(array_column($definition['fields'], 'key'))));
        if ($errors = RowImporter::mappingErrors($definition, $mapping, $table->columns)) {
            foreach ($errors as $field => $message) {
                $this->addError("mapping.$field", $message);
            }

            return;
        }

        $source = $this->sourceId ? DataSource::where('public_id', $this->sourceId)->firstOrFail() : new DataSource;
        $source->fill(['page_type_id' => $this->type->id, 'kind' => $this->kind, 'mapping' => $mapping]);
        if ($this->kind === 'sheet') {
            $sheet = GoogleSheet::fromLink($this->link);
            $source->fill(['sheet_id' => $sheet['id'], 'sheet_gid' => $sheet['gid'], 'name' => $source->name ?? "Google Sheet for {$this->type->name}"]);
        } else {
            $source->fill(['sheet_id' => null, 'sheet_gid' => null, 'name' => mb_substr($this->file->getClientOriginalName(), 0, 150)]);
        }
        $source->created_by ??= auth()->id();
        $source->save();
        $this->sourceId = $source->public_id;

        $this->result = RowImporter::import($this->type, $table, $mapping, $source);
        $source->forceFill(['last_result' => $this->result, 'last_error' => null, 'synced_at' => now()])->save();
        ActivityLog::record('data.imported', "Brought in {$source->name}: {$this->result['added']} added, {$this->result['updated']} updated");
    }

    private function table(): ?CsvTable
    {
        $this->resetErrorBag();
        if (! $this->type) {
            $this->addError('typeId', 'Pick a page type.');

            return null;
        }
        $isSheet = $this->kind === 'sheet';
        if (! $isSheet) {
            $this->kind = 'csv';
            $this->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt,tsv']], [
                'file.required' => 'Pick a CSV file.',
                'file.max' => 'The file is larger than 2 MB. Split it, or use a Google Sheet.',
                'file.extensions' => 'Pick a CSV file. In Excel, use "Save as" and pick CSV.',
            ]);
        }
        try {
            if ($isSheet) {
                $sheet = GoogleSheet::fromLink($this->link);

                return CsvTable::parse(GoogleSheet::fetch($sheet['id'], $sheet['gid']));
            }

            return CsvTable::parse($this->file->get());
        } catch (DataException $e) {
            $this->addError($isSheet ? 'link' : 'file', $e->getMessage());

            return null;
        }
    }

    public function render()
    {
        return view('livewire.data.import', [
            'types' => PageType::orderBy('name')->get(['id', 'workspace_id', 'public_id', 'name', 'status']),
            'addressFields' => $this->type ? PageTypeSchema::tokens($this->type->url_pattern) : [],
        ])->title($this->sourceId ? 'Data source' : 'Add data');
    }
}
