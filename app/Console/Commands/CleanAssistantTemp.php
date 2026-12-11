<?php

namespace App\Console\Commands;

use App\Services\AssistantAttachmentService;
use Illuminate\Console\Command;

class CleanAssistantTemp extends Command
{
    protected $signature = 'assistant:clean-temp';

    protected $description = 'Borra los archivos temporales del chat de Blessi (imágenes y tablas) que quedaron de más';

    public function handle(AssistantAttachmentService $attachments): int
    {
        $this->info('Archivos borrados: '.$attachments->clean());

        return self::SUCCESS;
    }
}
