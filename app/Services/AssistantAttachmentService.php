<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Imágenes que la persona adjunta en el chat. No se guardan: viven en storage/app/temp/assistant (con el prefijo chat_) solo
 * mientras el job las envía a Claude y se borran al terminar el turno, aunque falle. La limpieza programada es la red de seguridad.
 */
class AssistantAttachmentService
{
    private const PREFIX = 'chat_';

    private function dir(): string
    {
        return storage_path('app/temp/assistant');
    }

    /**
     * Guarda las imágenes subidas y devuelve su ruta y el nombre que tenían.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{path: string, name: string, size: int}>
     */
    public function store(array $files): array
    {
        if (! $files) {
            return [];
        }

        if (! is_dir($this->dir())) {
            mkdir($this->dir(), 0777, true);
        }

        $stored = [];

        try {
            foreach ($files as $file) {
                $name = self::PREFIX.Str::uuid().'.'.strtolower($file->extension() ?: 'png');
                $file->move($this->dir(), $name);

                $stored[] = [
                    'path' => $this->dir().DIRECTORY_SEPARATOR.$name,
                    'name' => Str::limit($file->getClientOriginalName(), 120, ''),
                    'size' => filesize($this->dir().DIRECTORY_SEPARATOR.$name),
                ];
            }
        } catch (\Throwable $e) {
            $this->delete($stored);

            throw $e;
        }

        return $stored;
    }

    /**
     * @param  array<int, array{path: string}>  $images
     */
    public function delete(array $images): void
    {
        foreach ($images as $image) {
            if (is_file($image['path'])) {
                @unlink($image['path']);
            }
        }
    }

    /**
     * Red de seguridad: borra los archivos del chat que quedaron de más (imágenes chat_* y tablas ds_chat_*) con más de
     * `temp_clean_minutes`. Solo toca esos dos prefijos: no los ds_ ni los archivos con nombre aleatorio del MCP.
     */
    public function clean(): int
    {
        $limit = now()->subMinutes(config('assistant_chat.temp_clean_minutes'))->getTimestamp();
        $deleted = 0;

        foreach (array_merge(glob($this->dir().'/chat_*') ?: [], glob($this->dir().'/ds_chat_*') ?: []) as $file) {
            if (is_file($file) && filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
