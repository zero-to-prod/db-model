<?php

declare(strict_types=1);

namespace ZeroToProd\DbModel\Internal\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ZeroToProd\DbModel\DatabaseSchema;
use ZeroToProd\DbModel\DataRenderer;
use ZeroToProd\DbModel\DataSettings;
use ZeroToProd\DbModel\SourceSchema;
use ZeroToProd\DbModel\TableRenderer;

/** @internal */
class GenerateCommand extends Command
{
    /** @var string */
    protected $signature = 'db-model:generate {--schema=App} {--connection=} {--database=} {--path=} {--table=* : Only these tables, repeatable} {--dry-run}';

    /** @var string */
    protected $description = 'Scaffold the PHP table enums, and data classes when configured, from the database schema';

    public function handle(): int
    {
        $schema = $this->option('schema');
        $option = $this->option('path');
        $connection = $this->option('connection');
        $database = $this->option('database');
        $SourceSchema = SourceSchema::make(is_string($schema) ? $schema : '');
        $TableRenderer = new TableRenderer($SourceSchema);
        // An asked for path takes everything, so that nothing is written elsewhere.
        $path = is_string($option) && $option !== '' ? $option : $SourceSchema->directory;
        $data_path = is_string($option) && $option !== '' ? $option : $SourceSchema->dataDirectory();
        $dry_run = $this->option('dry-run') === true;

        $tables = DatabaseSchema::read(
            is_string($database) && $database !== '' ? $database : null,
            is_string($connection) && $connection !== '' ? $connection : null,
        );

        $only = array_values(array_filter(
            (array) $this->option('table'),
            fn (mixed $name): bool => is_string($name) && $name !== '',
        ));

        if ($only !== []) {
            $missing = array_values(array_diff($only, array_keys($tables)));

            if ($missing !== []) {
                $this->components->error('No table named '.implode(', ', array_map(fn (string $name): string => "[{$name}]", $missing)).' was found to generate.');

                return self::FAILURE;
            }

            // Only the named tables are rendered, so neither the enums nor the data classes of the others are written.
            $tables = array_intersect_key($tables, array_flip($only));
        }

        $files = [];

        foreach ($tables as $TableDefinition) {
            $files[$path.'/'.$SourceSchema->className($TableDefinition->name).'.php'] = $TableRenderer->render($TableDefinition);
        }

        if ($SourceSchema->DataSettings instanceof DataSettings) {
            foreach (new DataRenderer($SourceSchema, $SourceSchema->DataSettings)->files($tables) as $class => $contents) {
                $files[$data_path.'/'.$class.'.php'] = $contents;
            }
        }

        File::ensureDirectoryExists($path);
        File::ensureDirectoryExists($data_path);

        foreach ($files as $file => $contents) {
            $status = match (true) {
                ! File::exists($file) => 'created',
                File::get($file) === $contents => 'unchanged',
                default => 'updated',
            };

            if ($status !== 'unchanged' && ! $dry_run) {
                File::put($file, $contents);
            }

            $this->components->twoColumnDetail(basename($file, '.php'), $status);
        }

        $artifacts = $SourceSchema->DataSettings instanceof DataSettings ? 'PHP table enums and data classes' : 'PHP table enums';

        $this->components->info($dry_run ? 'Nothing was written.' : 'The '.$artifacts.' were written to ['.implode('] and [', array_unique([$path, $data_path])).'].');

        return self::SUCCESS;
    }
}
