<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

class FileUploadHelper
{
    public static function uploadSingleImage($image, $folder, $existingFile = null)
    {
        // If there is an existing file, delete it
        if ($existingFile) {
            $oldImagePath = public_path('upload/' . $folder . '/' . basename($existingFile));
            if (file_exists($oldImagePath)) {
                unlink($oldImagePath); // Remove the old image file
            }
        }

        // Generate a custom filename
        $originalName = pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);
        $timestamp = date('Ymd_His');
        $customName = $originalName . '-' . $timestamp . '.' . $image->getClientOriginalExtension();

        // Move the file to the appropriate folder
        $image->move(public_path('upload/' . $folder), $customName);

        // Return the URL to the stored image
        return asset('upload/' . $folder . '/' . $customName);
    }

    public static function uploadMultipleImages($images, $folder)
    {
        $uploadedImages = [];

        foreach ($images as $image) {
            // Use the single image upload method for each image
            $uploadedImages[] = ['url' => self::uploadSingleImage($image, $folder)];
        }

        return $uploadedImages; // Return an array of image URLs
    }
}