<?php

namespace App\Console\Commands;

use App\Services\ContactoInboxStore;
use Illuminate\Console\Command;

class ListContactoInboxCommand extends Command
{
    protected $signature = 'contacto:inbox-list {--limit=10 : Número de envíos recientes}';

    protected $description = 'Lista los últimos envíos del formulario contacto (transport inbox)';

    public function handle(ContactoInboxStore $inbox): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $items = $inbox->latest($limit);

        if ($items === []) {
            $this->warn('No hay envíos en '.$inbox->directory());

            return self::SUCCESS;
        }

        $this->info('Últimos '.$limit.' envíos (más recientes primero):');
        $this->newLine();

        foreach ($items as $item) {
            $r = $item['record'];
            $this->line(sprintf(
                '[%s] %s — %s <%s> — %s / %s',
                $r['received_at'] ?? '?',
                $r['municipio'] ?? '',
                $r['nombre'] ?? '',
                $r['email'] ?? '',
                $r['servicio'] ?? '',
                basename($item['path']),
            ));
            $msg = (string) ($r['mensaje'] ?? '');
            if ($msg !== '') {
                $preview = mb_strlen($msg) > 80 ? mb_substr($msg, 0, 80).'…' : $msg;
                $this->line('  '.$preview);
            }
            $this->newLine();
        }

        return self::SUCCESS;
    }
}