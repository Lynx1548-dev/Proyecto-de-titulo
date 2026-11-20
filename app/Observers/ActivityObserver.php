<?php

namespace App\Observers;

use App\Services\ActivityRecorder;
use Illuminate\Database\Eloquent\Model;

class ActivityObserver
{
    public function __construct(private ActivityRecorder $recorder) {}

    public function created(Model $model): void
    {
        $this->recorder->record('created', $model, auth()->id());
    }

    public function updated(Model $model): void
    {
        $fields = array_values(array_diff(array_keys($model->getChanges()), ['created_at', 'updated_at', 'remember_token', 'deleted_at']));
        if ($fields !== []) {
            sort($fields);
            $this->recorder->record('updated', $model, auth()->id(), $fields);
        }
    }

    public function deleted(Model $model): void
    {
        $this->recorder->record('deleted', $model, auth()->id());
    }

    public function restored(Model $model): void
    {
        $this->recorder->record('restored', $model, auth()->id());
    }
}
