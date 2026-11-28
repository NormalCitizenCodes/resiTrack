<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One file a resident uploaded with their registration (an ID, a certificate). Kept on the
 * private `documents` disk and only ever streamed to the resident who sent it or to barangay
 * staff of their barangay, never linked publicly.
 *
 * @property int $id
 * @property int $submission_id
 * @property string $type
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 */
class RegistrationDocument extends Model
{
    protected $fillable = [
        'submission_id',
        'type',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    protected static function booted(): void
    {
        // The row and the file go together, so a removed document leaves nothing behind.
        static::deleted(fn (RegistrationDocument $document) => Storage::disk('documents')->delete($document->path));
    }

    public function label(): string
    {
        return RegistrationSubmission::DOCUMENT_TYPES[$this->type] ?? 'Document';
    }

    /** @return BelongsTo<RegistrationSubmission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(RegistrationSubmission::class, 'submission_id');
    }
}
