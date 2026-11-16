<?php

namespace App\Helpers;

use App\Models\Attachment;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class FileUploadHelper
{
    /**
     * Upload a single file and return full metadata including full URL.
     */
    public static function uploadAttachment(
        UploadedFile $file,
        string $folder, // e.g., "student/attachment"
        int $addedBy,
        ?string $attachableType = null,
        ?int $attachableId = null,
        ?string $existingFile = null
    ) {
        // Ensure the directory exists with 0777
        $fullPath = storage_path("app/{$folder}");
        if (!is_dir($fullPath)) {
            mkdir($fullPath, 0777, true);
        }

        // Use the public disk to make files accessible via URL
        $disk = 'public';

        // Delete old file if provided
        if ($existingFile) {

            // Extract relative path like students/attachment/foo.jpg
            $relativePath = str_replace(asset('storage') . '/', '', $existingFile);
            // Let the year lock reject the deletion before touching the file.
            Attachment::where('file_path', $existingFile)->delete();

            if (Storage::disk($disk)->exists($relativePath)) {
                Storage::disk($disk)->delete($relativePath);
            }
        }

        // Determine attachment type
        $extension = strtolower($file->getClientOriginalExtension());
        $attachmentType = $extension === 'pdf' ? 'pdf' : 'image';

        // Generate file name
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $timestamp = now()->format('Y_m_d_His');
        $customName = Str::slug($originalName) . '_' . $timestamp . '.' . $extension;

        // Store file (in storage/app/$folder)
        $storedPath = $file->storeAs($folder, $customName, $disk); // Relative to "storage/app"

        // Public full URL
        $publicPath = 'storage/' . $storedPath;
        $fullUrl = asset($publicPath); // Full usable URL for frontend

        return Attachment::create([
            'attachable_type' => $attachableType,
            'attachable_id'   => $attachableId,
            'attachment_type' => $attachmentType,
            'file_path'       => $fullUrl,
            'added_by'        => $addedBy,
        ]);
    }

    /**
     * Upload multiple files and return metadata for each.
     */
    public static function uploadMultipleAttachments(
        array $files,
        string $folder,
        int $addedBy,
        ?string $attachableType = null,
        ?int $attachableId = null,
        array $existingFiles = []
    ) {
        $results = [];

        foreach ($files as $index => $file) {
            $existing = $existingFiles[$index] ?? null;

            $results[] = self::uploadAttachment(
                $file,
                $folder,
                $addedBy,
                $attachableType,
                $attachableId,
                $existing
            );
        }

        return $results;
    }

    public static function deleteAttachments(string|array $filePaths): void
    {
        $paths = is_array($filePaths) ? $filePaths : [$filePaths];
        $disk = 'public';

        foreach ($paths as $path) {
            if (!$path) continue;

            // 1. Extract relative path for Storage::delete
            $relativePath = str_replace(asset('storage') . '/', '', $path);
            
            // Check database locks before deleting the physical file.
            Attachment::where('file_path', $path)->delete();

            if (Storage::disk($disk)->exists($relativePath)) {
                Storage::disk($disk)->delete($relativePath);
            }

        }
    }
}
