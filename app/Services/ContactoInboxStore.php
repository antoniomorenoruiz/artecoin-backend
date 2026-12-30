<?php

namespace App\Services;

use Illuminate\Support\Str;

class ContactoInboxStore
{
    public function directory(): string
    {
        return storage_path('app/private/contacto-inbox');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?string $clientIp = null): string
    {
        $dir = $this->directory();
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear el directorio contacto-inbox.');
        }

        $id = Str::uuid()->toString();
        $receivedAt = now()->toIso8601String();
        $safeStamp = now()->format('Ymd_His');

        $record = [
            'id' => $id,
            'received_at' => $receivedAt,
            'client_ip' => $clientIp,
            'entidad' => (string) ($data['entidad'] ?? ''),
            'municipio' => (string) ($data['municipio'] ?? ''),
            'provincia' => (string) ($data['provincia'] ?? ''),
            'nombre' => (string) ($data['nombre'] ?? ''),
            'email' => (string) ($data['email'] ?? ''),
            'phone' => (string) ($data['phone'] ?? ''),
            'servicio' => (string) ($data['servicio'] ?? ''),
            'mensaje' => (string) ($data['mensaje'] ?? ''),
            'cookiesAccepted' => (bool) ($data['cookiesAccepted'] ?? false),
        ];

        $filename = $safeStamp.'_'.$id.'.json';
        $path = $dir.DIRECTORY_SEPARATOR.$filename;

        file_put_contents(
            $path,
            json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n",
            LOCK_EX,
        );

        return $path;
    }

    /**
     * @return array<int, array{path: string, record: array<string, mixed>}>
     */
    public function latest(int $limit = 10): array
    {
        $dir = $this->directory();
        if (! is_dir($dir)) {
            return [];
        }

        $files = glob($dir.DIRECTORY_SEPARATOR.'*.json') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        $out = [];
        foreach (array_slice($files, 0, max(1, $limit)) as $path) {
            $raw = file_get_contents($path);
            $record = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($record)) {
                continue;
            }
            $out[] = ['path' => $path, 'record' => $record];
        }

        return $out;
    }
}