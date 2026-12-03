<?php

namespace App\WorkOrders;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class WorkOrderFiles
{
    public function stage(array $uploads): array
    {
        $files = [];
        $disk = Storage::disk('local');
        try {
            foreach ($uploads as $upload) {
                $path = $disk->putFileAs('work-orders/outgoing', $upload, (string) Str::uuid());
                if ($path === false) {
                    throw new RuntimeException(__('work_orders.errors.file_storage'));
                }

                $files[] = [
                    'path' => $path,
                    'mime' => $upload->getMimeType(),
                    'name' => Str::limit(preg_replace('~[/\\\\\p{C}]+~u', '_', $upload->getClientOriginalName()) ?: 'image', 150, ''),
                ];
            }
        } catch (Throwable $exception) {
            $this->delete($files);
            throw $exception;
        }

        return $files;
    }

    public function delete(array $files): void
    {
        if ($files !== []) {
            Storage::disk('local')->delete(array_column($files, 'path'));
        }
    }
}
