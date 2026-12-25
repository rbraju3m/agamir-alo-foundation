<?php

namespace App\Models\Concerns;

use App\Services\Audit;
use Illuminate\Support\Arr;

/**
 * Writes an audit line whenever the model is created, updated or deleted.
 *
 * It works through model events, so a mass query such as `User::query()->update()` is not logged.
 */
trait LogsChanges
{
    /** The part of the system this record belongs to, such as "users". */
    abstract public function auditModule(): string;

    /** What people call this record. */
    abstract public function auditLabel(): string;

    /**
     * Columns whose change is logged without the value.
     *
     * @return list<string>
     */
    public function auditMasked(): array
    {
        return [];
    }

    /**
     * Columns that are not worth logging.
     *
     * @return list<string>
     */
    public function auditIgnored(): array
    {
        return [];
    }

    public static function bootLogsChanges(): void
    {
        static::created(fn (self $model) => $model->logChange('created', null, $model->getAttributes()));
        static::deleted(fn (self $model) => $model->logChange('deleted', $model->getOriginal(), null));

        static::updated(function (self $model): void {
            $new = $model->getChanges();
            $old = Arr::only($model->getPrevious(), array_keys($new));

            if ($model->auditable($new) !== []) {
                $model->logChange('updated', $old, $new);
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function logChange(string $event, ?array $old, ?array $new): void
    {
        Audit::write(
            $event,
            $this->auditModule(),
            $this,
            $this->auditLabel(),
            $old === null ? null : $this->auditable($old),
            $new === null ? null : $this->auditable($new),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function auditable(array $values): array
    {
        $values = Arr::except($values, ['id', 'created_at', 'updated_at', 'created_by', 'updated_by', ...$this->auditIgnored()]);

        foreach ($this->auditMasked() as $column) {
            if (isset($values[$column])) {
                $values[$column] = '•••';
            }
        }

        return $values;
    }
}
