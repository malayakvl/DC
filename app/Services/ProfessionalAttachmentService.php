<?php

namespace App\Services;

use App\Models\ProfessionalAttachment;
use App\Models\ProfessionalProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfessionalAttachmentService
{
    private const DISK = 'local';

    private function allowedTypes(): array
    {
        return [
            'education' => 'educations',
            'qualification' => 'qualifications',
            'certificate' => 'certificates',
            'document' => 'documents',
        ];
    }

    public function resolveAttachable(
        ProfessionalProfile $profile,
        string $type,
        int $id,
        bool $lock = false
    ): Model {
        $relation = $this->allowedTypes()[$type] ?? null;

        abort_unless($relation, 404);

        $query = $profile->{$relation}();

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    public function upload(
        ProfessionalProfile $profile,
        string $type,
        int $attachableId,
        UploadedFile $file,
        ?string $title = null
    ): ProfessionalAttachment {
        $attachable = $this->resolveAttachable(
            $profile,
            $type,
            $attachableId
        );

        $directory = sprintf(
            'professional-profiles/%d/attachments/%s/%d',
            $profile->user_id,
            $type,
            $attachable->id
        );

        $path = $file->store(
            $directory,
            self::DISK
        );

        if (!$path) {
            throw new RuntimeException(
                'Не вдалося зберегти файл'
            );
        }

        try {
            return DB::transaction(function () use (
                $profile,
                $type,
                $attachableId,
                $file,
                $title,
                $path
            ) {
                $attachable = $this->resolveAttachable(
                    $profile,
                    $type,
                    $attachableId,
                    true
                );

                return $attachable->attachments()->create([
                    'professional_profile_id' => $profile->id,
                    'title' => $title,
                    'original_name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'disk' => self::DISK,
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->deletePhysicalFile(self::DISK, $path);

            throw $exception;
        }
    }

    public function findOwnedAttachment(
        ProfessionalProfile $profile,
        int $attachmentId
    ): ProfessionalAttachment {
        $attachment = $profile->attachments()
            ->findOrFail($attachmentId);

        $this->resolveAttachable(
            $profile,
            $attachment->attachable_type,
            $attachment->attachable_id
        );

        return $attachment;
    }

    /**
     * Видалення окремого вкладення.
     */
    public function delete(
        ProfessionalProfile $profile,
        int $attachmentId
    ): void {
        DB::transaction(function () use (
            $profile,
            $attachmentId
        ) {
            $attachment = $this->findOwnedAttachment(
                $profile,
                $attachmentId
            );

            $attachable = $this->resolveAttachable(
                $profile,
                $attachment->attachable_type,
                $attachment->attachable_id,
                true
            );

            $attachment = $attachable->attachments()
                ->where('professional_profile_id', $profile->id)
                ->lockForUpdate()
                ->findOrFail($attachmentId);

            $this->deleteAttachmentRecord($attachment);
        });
    }

    /**
     * Видалення всіх вкладень конкретного запису.
     */
    public function deleteAllForAttachable(
        ProfessionalProfile $profile,
        string $type,
        int $attachableId
    ): void {
        DB::transaction(function () use (
            $profile,
            $type,
            $attachableId
        ) {
            $attachable = $this->resolveAttachable(
                $profile,
                $type,
                $attachableId,
                true
            );

            $attachments = $attachable->attachments()
                ->where('professional_profile_id', $profile->id)
                ->lockForUpdate()
                ->get();

            foreach ($attachments as $attachment) {
                $this->deleteAttachmentRecord($attachment);
            }
        });
    }

    /**
     * Видалення запису з БД та планування
     * фізичного видалення після коміту.
     */
    private function deleteAttachmentRecord(
        ProfessionalAttachment $attachment
    ): void {
        $disk = $attachment->disk;
        $path = $attachment->path;

        if (!$attachment->delete()) {
            throw new RuntimeException(
                'Не вдалося видалити запис вкладення'
            );
        }

        DB::afterCommit(function () use ($disk, $path) {
            $this->deletePhysicalFile($disk, $path);
        });
    }

    /**
     * Безпечне фізичне видалення файлу.
     */
    private function deletePhysicalFile(
        string $disk,
        string $path
    ): void {
        try {
            if (!Storage::disk($disk)->delete($path)) {
                report(new RuntimeException(
                    "Не вдалося видалити файл: {$path}"
                ));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}