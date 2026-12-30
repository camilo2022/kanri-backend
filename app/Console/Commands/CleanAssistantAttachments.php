<?php

namespace App\Console\Commands;

use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CleanAssistantAttachments extends Command
{
    protected $signature = 'assistant:clean-attachments';

    protected $description = 'Borra los adjuntos guardados del chat de Blessi que ya cumplieron sus días de vida y las conversaciones vacías de más de 24 horas';

    public function handle(AssistantAttachmentService $attachments, AssistantChatService $chat): int
    {
        $empty = $chat->purgeEmptyConversations();
        $result = $attachments->purgeExpired();

        Log::channel('assistant')->info('adjuntos guardados', [
            'mb_guardados' => $result['stored_mb'],
            'mb_borrados' => $result['deleted_mb'],
            'conversaciones_vacias_borradas' => $empty,
        ]);
        $this->info("MB borrados: {$result['deleted_mb']} · MB guardados: {$result['stored_mb']} · Conversaciones vacías borradas: {$empty}");

        return self::SUCCESS;
    }
}
