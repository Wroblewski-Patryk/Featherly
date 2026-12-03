<?php

namespace App\Console\Commands;

use App\Exceptions\StoredHtmlSanitizationException;
use App\Models\ComposedBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\Revision;
use App\Models\Template;
use App\Services\StoredHtmlSanitizer;
use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;
use Throwable;

final class BackfillStoredHtml extends Command
{
    private const POLICY_VERSION = 'stored-html-v1';

    private const MINIMUM_SYMFONY_VERSION = '7.4.13.0';

    private const MAXIMUM_SYMFONY_VERSION = '8.0.0.0';

    private const MAXIMUM_BATCH_SIZE = 1000;

    /** @var array<string, class-string<Model>> */
    private const ROOT_MODELS = [
        'Page' => Page::class,
        'Post' => Post::class,
        'Project' => Project::class,
        'Template' => Template::class,
        'ComposedBlock' => ComposedBlock::class,
    ];

    protected $signature = 'stored-html:backfill
        {--apply : Persist sanitized content; the default is a read-only dry-run}
        {--batch-size=100 : Number of ordered record identifiers loaded per batch (1-1000)}
        {--backup-reference= : Protected database backup identifier required for apply mode}
        {--acknowledge-protected-backup : Confirm that the backup is protected and restorable}
        {--security-approval= : Security approval reference required for production apply}
        {--operations-approval= : Database/operations approval reference required for production apply}';

    protected $description = 'Inventory or normalize legacy Block Builder HTML with the stored-html-v1 policy';

    /** @var array{scanned: int, changed: int, skipped: int, errors: int} */
    private array $totals = [
        'scanned' => 0,
        'changed' => 0,
        'skipped' => 0,
        'errors' => 0,
    ];

    /** @var array<string, array{scanned: int, changed: int, skipped: int, errors: int}> */
    private array $byModel = [];

    public function __construct(private readonly StoredHtmlSanitizer $storedHtmlSanitizer)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->totals = [
            'scanned' => 0,
            'changed' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];
        $this->byModel = [];
        foreach (array_keys(self::ROOT_MODELS) as $modelName) {
            $this->initializeModelCounters($modelName);
            $this->initializeModelCounters(sprintf('Revision<%s>', $modelName));
        }

        $apply = (bool) $this->option('apply');
        $batchSize = filter_var($this->option('batch-size'), FILTER_VALIDATE_INT);

        if (! is_int($batchSize) || $batchSize < 1 || $batchSize > self::MAXIMUM_BATCH_SIZE) {
            $this->error('Preflight failed: batch size must be an integer between 1 and 1000.');

            return self::FAILURE;
        }

        if (! $this->passesPolicyPreflight()) {
            return self::FAILURE;
        }

        if ($apply && ! $this->passesApplyPreflight()) {
            return self::FAILURE;
        }

        $this->line(sprintf(
            'stored-html-v1 mode=%s batch_size=%d policy=%s',
            $apply ? 'apply' : 'dry-run',
            $batchSize,
            self::POLICY_VERSION,
        ));

        if ($apply) {
            $this->line(sprintf(
                'protected_backup_acknowledged=yes backup_reference_hash=%s',
                $this->referenceHash((string) $this->option('backup-reference')),
            ));
        }

        foreach (self::ROOT_MODELS as $modelName => $modelClass) {
            $this->processRootModel($modelName, $modelClass, $batchSize, $apply);
        }

        $this->processRevisions($batchSize, $apply);
        $this->writeSummary($apply);

        return $this->totals['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function passesPolicyPreflight(): bool
    {
        if (
            config('stored_html.policy_version') !== self::POLICY_VERSION
            || $this->storedHtmlSanitizer->policyVersion() !== self::POLICY_VERSION
        ) {
            $this->error('Preflight failed: configured stored HTML policy does not match stored-html-v1.');

            return false;
        }

        if (! InstalledVersions::isInstalled('symfony/html-sanitizer')) {
            $this->error('Preflight failed: the stored-html-v1 sanitizer dependency is unavailable.');

            return false;
        }

        $version = InstalledVersions::getVersion('symfony/html-sanitizer');
        if (
            ! is_string($version)
            || version_compare($version, self::MINIMUM_SYMFONY_VERSION, '<')
            || version_compare($version, self::MAXIMUM_SYMFONY_VERSION, '>=')
        ) {
            $this->error('Preflight failed: the installed sanitizer dependency is outside the approved stored-html-v1 range.');

            return false;
        }

        return true;
    }

    private function passesApplyPreflight(): bool
    {
        $backupReference = trim((string) $this->option('backup-reference'));
        if ($backupReference === '' || ! (bool) $this->option('acknowledge-protected-backup')) {
            $this->error('Apply refused: provide a protected backup reference and explicit backup acknowledgement.');

            return false;
        }

        if (! app()->environment('production')) {
            return true;
        }

        if (
            trim((string) $this->option('security-approval')) === ''
            || trim((string) $this->option('operations-approval')) === ''
        ) {
            $this->error('Production apply refused: Security and database/operations approval references are required.');

            return false;
        }

        return true;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function processRootModel(string $modelName, string $modelClass, int $batchSize, bool $apply): void
    {
        $modelClass::query()
            ->select('id')
            ->orderBy('id')
            ->chunkById($batchSize, function ($records) use ($modelName, $modelClass, $apply): void {
                foreach ($records as $record) {
                    $this->processRecord($modelName, $modelClass, $record->getKey(), $apply);
                }
            });
    }

    private function processRevisions(int $batchSize, bool $apply): void
    {
        $rootTypes = array_values(self::ROOT_MODELS);

        Revision::query()
            ->select(['id', 'revisionable_type'])
            ->whereIn('revisionable_type', $rootTypes)
            ->orderBy('id')
            ->chunkById($batchSize, function ($revisions) use ($apply): void {
                foreach ($revisions as $revision) {
                    $revisionableType = $revision->getAttribute('revisionable_type');
                    if (! is_string($revisionableType)) {
                        $this->recordError('Revision<Unknown>', $revision->getKey(), new RuntimeException('Unexpected revision type.'));

                        continue;
                    }

                    $rootName = array_search($revisionableType, self::ROOT_MODELS, true);
                    if (! is_string($rootName)) {
                        $this->recordError('Revision<Unknown>', $revision->getKey(), new RuntimeException('Unexpected revision type.'));

                        continue;
                    }

                    $this->processRecord(
                        sprintf('Revision<%s>', $rootName),
                        Revision::class,
                        $revision->getKey(),
                        $apply,
                    );
                }
            });
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function processRecord(string $modelName, string $modelClass, mixed $recordId, bool $apply): void
    {
        $this->increment($modelName, 'scanned');

        try {
            $result = $apply
                ? DB::transaction(function () use ($modelClass, $recordId): array {
                    $record = $modelClass::query()->whereKey($recordId)->lockForUpdate()->firstOrFail();
                    $result = $this->inspectContent($this->decodeRawContent($record));

                    if ($result['changed_paths'] !== []) {
                        $attributes = $record->getAttributes();
                        $attributes['content'] = $this->encodeContent($result['sanitized']);
                        $record->setRawAttributes($attributes);
                        $record->save();
                    }

                    return $result;
                }, 1)
                : $this->inspectRecord($modelClass, $recordId);

            if ($result['changed_paths'] === []) {
                $this->increment($modelName, 'skipped');

                return;
            }

            $this->increment($modelName, 'changed');
            $status = $apply ? 'changed' : 'candidate';
            $this->line(sprintf(
                'status=%s model=%s id=%s changed_paths=%s before_sha256=%s after_sha256=%s',
                $status,
                $modelName,
                (string) $recordId,
                implode(',', $result['changed_paths']),
                $result['before_hash'],
                $result['after_hash'],
            ));
            Log::info('stored-html-v1 legacy record result', [
                'policy_version' => self::POLICY_VERSION,
                'mode' => $apply ? 'apply' : 'dry-run',
                'status' => $status,
                'model_type' => $modelName,
                'record_id' => (string) $recordId,
                'changed_field_paths' => $result['changed_paths'],
                'before_sha256' => $result['before_hash'],
                'after_sha256' => $result['after_hash'],
            ]);
        } catch (Throwable $exception) {
            $this->recordError($modelName, $recordId, $exception);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array{sanitized: array<mixed>|null, changed_paths: list<string>, before_hash: string, after_hash: string}
     */
    private function inspectRecord(string $modelClass, mixed $recordId): array
    {
        $record = $modelClass::query()->whereKey($recordId)->firstOrFail();

        return $this->inspectContent($this->decodeRawContent($record));
    }

    /**
     * @return array{sanitized: array<mixed>|null, changed_paths: list<string>, before_hash: string, after_hash: string}
     */
    private function inspectContent(mixed $content): array
    {
        if ($content === null) {
            $hash = $this->contentHash(null);

            return [
                'sanitized' => null,
                'changed_paths' => [],
                'before_hash' => $hash,
                'after_hash' => $hash,
            ];
        }

        if (! is_array($content)) {
            throw new StoredHtmlSanitizationException('stored_html_malformed_shape', 'content');
        }

        $sanitized = $this->storedHtmlSanitizer->sanitizeTree($content, 'content');
        $changedPaths = $this->changedPaths($content, $sanitized, 'content');
        sort($changedPaths, SORT_STRING);

        return [
            'sanitized' => $sanitized,
            'changed_paths' => $changedPaths,
            'before_hash' => $this->contentHash($content),
            'after_hash' => $this->contentHash($sanitized),
        ];
    }

    /**
     * @return list<string>
     */
    private function changedPaths(mixed $before, mixed $after, string $path): array
    {
        if (! is_array($before) || ! is_array($after)) {
            return $before === $after ? [] : [$path];
        }

        $paths = [];
        $keys = array_unique([...array_keys($before), ...array_keys($after)]);
        foreach ($keys as $key) {
            $childPath = $path.'.'.(string) $key;
            if (! array_key_exists($key, $before) || ! array_key_exists($key, $after)) {
                $paths[] = $childPath;

                continue;
            }

            array_push($paths, ...$this->changedPaths($before[$key], $after[$key], $childPath));
        }

        return $paths;
    }

    private function contentHash(mixed $content): string
    {
        $json = $this->encodeContent($this->canonicalize($content), 'stored_html_hash_failure');

        return hash('sha256', $json);
    }

    private function decodeRawContent(Model $record): mixed
    {
        $rawContent = $record->getRawOriginal('content');
        if ($rawContent === null || is_array($rawContent)) {
            return $rawContent;
        }

        if (! is_string($rawContent)) {
            throw new StoredHtmlSanitizationException('stored_html_malformed_shape', 'content');
        }

        try {
            return json_decode($rawContent, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new StoredHtmlSanitizationException('stored_html_malformed_shape', 'content', $exception);
        }
    }

    private function encodeContent(mixed $content, string $errorCode = 'stored_html_persistence_failure'): string
    {
        try {
            return json_encode(
                $content,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new StoredHtmlSanitizationException($errorCode, 'content', $exception);
        }
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $child) {
            $value[$key] = $this->canonicalize($child);
        }

        return $value;
    }

    private function recordError(string $modelName, mixed $recordId, Throwable $exception): void
    {
        $this->increment($modelName, 'errors');

        $errorCode = $exception instanceof StoredHtmlSanitizationException
            ? $exception->errorCode()
            : class_basename($exception);
        $fieldPath = $exception instanceof StoredHtmlSanitizationException
            ? $exception->fieldPath()
            : 'content';

        $this->error(sprintf(
            'status=error model=%s id=%s field_path=%s error=%s',
            $modelName,
            (string) $recordId,
            $fieldPath,
            $errorCode,
        ));
        Log::warning('stored-html-v1 legacy record error', [
            'policy_version' => self::POLICY_VERSION,
            'model_type' => $modelName,
            'record_id' => (string) $recordId,
            'field_path' => $fieldPath,
            'error' => $errorCode,
        ]);
    }

    /**
     * @param  'scanned'|'changed'|'skipped'|'errors'  $counter
     */
    private function increment(string $modelName, string $counter): void
    {
        $this->initializeModelCounters($modelName);

        $this->byModel[$modelName][$counter]++;
        $this->totals[$counter]++;
    }

    private function initializeModelCounters(string $modelName): void
    {
        $this->byModel[$modelName] ??= [
            'scanned' => 0,
            'changed' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];
    }

    private function writeSummary(bool $apply): void
    {
        ksort($this->byModel, SORT_STRING);
        foreach ($this->byModel as $modelName => $counts) {
            $this->line(sprintf(
                'summary model=%s scanned=%d changed=%d skipped=%d errors=%d',
                $modelName,
                $counts['scanned'],
                $counts['changed'],
                $counts['skipped'],
                $counts['errors'],
            ));
        }

        $summary = [
            'policy_version' => self::POLICY_VERSION,
            'mode' => $apply ? 'apply' : 'dry-run',
            ...$this->totals,
        ];
        if ($apply) {
            $summary['backup_reference_hash'] = $this->referenceHash((string) $this->option('backup-reference'));
        }
        if ($apply && app()->environment('production')) {
            $summary['security_approval_hash'] = $this->referenceHash((string) $this->option('security-approval'));
            $summary['operations_approval_hash'] = $this->referenceHash((string) $this->option('operations-approval'));
        }

        $this->line(sprintf(
            'summary total scanned=%d changed=%d skipped=%d errors=%d',
            $this->totals['scanned'],
            $this->totals['changed'],
            $this->totals['skipped'],
            $this->totals['errors'],
        ));
        Log::info('stored-html-v1 legacy backfill summary', $summary);
    }

    private function referenceHash(string $reference): string
    {
        return hash('sha256', trim($reference));
    }
}
