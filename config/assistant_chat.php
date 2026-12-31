<?php

return [
    'model' => env('ASSISTANT_CHAT_MODEL', 'claude-haiku-5-5'),

    // Modelos que la persona puede elegir en el chat (id de Claude => nombre que ve). Se usa el modelo por defecto
    // si no elige (`model`, más arriba); cada id debe tener su precio en `prices`.
    'models' => [
        'claude-sonnet-5-5' => 'Sonnet',
        'claude-haiku-5-5' => 'Haiku',
    ],

    // Preguntas sugeridas que sirven a cualquier persona (se agregan al final de las que salen de las guías).
    'suggestions_always' => [
        [
            'icon' => 'help',
            'title' => '¿Qué puedes hacer?',
            'description' => 'Conoce lo que Blessi puede consultar por ti.',
            'question' => '¿Qué puedes hacer por mí?',
        ],
    ],

    // Esfuerzo de razonamiento de Claude (low, medium o high): menos esfuerzo = respuestas más rápidas y baratas.
    'effort' => env('ASSISTANT_CHAT_EFFORT', 'low'),

    // Mensajes anteriores (de la persona y de Blessi) que se reenvían a Claude en cada pregunta: menos mensajes = menos tokens.
    'history_messages' => (int) env('ASSISTANT_CHAT_HISTORY_MESSAGES', 20),

    'title_max_length' => 60,

    'max_steps' => 6,
    'max_tokens' => 4000,

    // Presupuesto de tiempo de un turno completo (empieza cuando arranca el job; menor que `job_timeout_seconds`, con margen para
    // guardar y avisar). Cada llamada a Claude espera lo menor entre `call_timeout_seconds` y lo que queda del presupuesto; pasados
    // `turn_tools_cutoff_seconds` las herramientas ya no ejecutan y Claude responde con lo que tiene; con menos de
    // `turn_min_call_seconds` restantes no se hace otra llamada.
    'turn_budget_seconds' => 95,
    'call_timeout_seconds' => 60,
    'turn_tools_cutoff_seconds' => 75,
    'turn_min_call_seconds' => 8,

    // Cola de los turnos de Blessi (worker propio, separado de `notification`), tiempo máximo del job (menor que el
    // retry_after de la cola) y vencimiento de seguridad del turno activo de cada persona (un turno a la vez, cola incluida; se
    // suelta al terminar el turno y solo vence si el worker se cae). Debe igualar el tope total de espera de la pantalla.
    'queue' => 'assistant',
    'queue_connection' => 'database-assistant',
    'job_timeout_seconds' => 110,
    'lock_seconds' => 300,

    'messages_per_day' => (int) env('ASSISTANT_CHAT_MESSAGES_PER_DAY', 100),
    'timezone' => 'America/Bogota',
    'max_rows' => 50,
    'run_ttl_minutes' => 10,

    // Tablas en pantalla: filas máximas de una tabla, tablas máximas por respuesta, filas de muestra que recibe Claude y
    // días que se conservan las filas en el servidor (la tabla se ve siempre como se respondió; pasado ese tiempo ya no está
    // disponible). Hasta `table_inline_max_rows` filas la tabla se dibuja directo en el chat (display inline); con más, en una ventana (window).
    'table_inline_max_rows' => 10,
    'table_max_rows' => 5000,
    'table_max_per_answer' => 3,
    'table_sample_rows' => 20,
    'table_days' => 90,

    // Enlaces a documentos y fotos (herramienta get_link): máximo por respuesta.
    'link_max_per_answer' => 6,

    // Adjuntos que la persona envía: máximo por mensaje (imágenes y archivos juntos), tamaño de cada imagen y de cada PDF en KB,
    // páginas máximas sumando los PDF de un mensaje, KB máximos sumando todos los adjuntos de un mensaje (la API de Claude
    // rechaza peticiones de más de 32 MB y el base64 pesa un tercio más), modelo fijo cuando el mensaje lleva adjuntos (debe estar en `prices`) y
    // minutos después de los cuales la limpieza programada borra los archivos temporales que quedaron de más.
    'attachment_max_count' => 3,
    'image_max_kb' => 5120,
    'pdf_max_kb' => 10240,
    'pdf_max_pages' => 20,
    'attachment_max_total_kb' => (int) env('ASSISTANT_CHAT_ATTACHMENT_MAX_TOTAL_KB', 15360),
    'excel_max_kb' => 2048,
    'excel_max_rows' => 2000,
    'excel_max_columns' => 30,
    'image_model' => env('ASSISTANT_CHAT_IMAGE_MODEL', 'claude-sonnet-5-5'),
    // Días que se guardan los adjuntos para poder verlos en pantalla: la tarea diaria borra las carpetas de fecha vencidas.
    'attachment_days' => (int) env('ASSISTANT_CHAT_ATTACHMENT_DAYS', 7),

    // Minutos que viven las tablas en caché (ds_chat_*) y los restos huérfanos antes de que la limpieza por hora los borre.
    'temp_clean_minutes' => 60,

    // Acciones de escritura de Blessi. Solo las de esta lista blanca, con el permiso `assistant.chat.write`, con cualquier
    // modelo y nunca en un mensaje con adjuntos. Blessi propone, la persona confirma en una tarjeta que vence a los
    // `ticket_minutes` y la ejecución usa la misma ruta y los mismos permisos que la pantalla. `fields` son los campos que Blessi puede
    // mandar y `editable` los que la persona puede cambiar en la tarjeta. Las de programación están declaradas pero apagadas
    // hasta su etapa.
    // Permisos (directos) que dejan ver cada tipo de dato desde Blessi; basta uno. Gestión de producción se ve en todos los procesos
    // (consultarla es el permiso de la ruta que abre su pantalla; programar_gestion es para la intención de programar);
    // el turno, la trazabilidad y lo producido, solo en los procesos asignados (App\Services\AssistantAccessService).
    'access' => [
        'gestion' => ['management.production.find'],
        'programar_gestion' => ['management.production.find', 'management.production.save'],
        'turno' => ['productivity.find'],
        'trazabilidad' => ['movements.all'],
        'producido' => ['productivity.productivity_details.all'],
        'programar_turno' => ['productivity.productivity_details.store'],
    ],

    'write' => [
        'permission' => 'assistant.chat.write',
        'ticket_minutes' => (int) env('ASSISTANT_CHAT_WRITE_TICKET_MINUTES', 30),
        // Tarjetas de lotes en lista (sin tope de lotes): segundos que el servidor dedica a prepararlas en un turno; lo que no alcanza queda guardado
        // en el mensaje y se procesa con «continúa» sin que Claude lo reenvíe.
        'batch_seconds' => (int) env('ASSISTANT_CHAT_BATCH_SECONDS', 70),
        'actions' => [
            'approve_transfer' => [
                'enabled' => true,
                'kind' => 'approve',
                'method' => 'POST',
                'path' => '/movements/approve',
                'title' => 'Aprobar traslado',
                'confirm_label' => 'Aprobar',
                'fields' => ['movement_detail_id', 'quantities', 'observation'],
                'editable' => ['quantities', 'observation'],
                'done' => 'Listo: el traslado {reference} quedó aprobado.',
            ],
            'decline_transfer' => [
                'enabled' => true,
                'kind' => 'decline',
                'method' => 'POST',
                'path' => '/movements/decline',
                'title' => 'Rechazar traslado',
                'confirm_label' => 'Rechazar',
                'fields' => ['movement_detail_id', 'observation'],
                'editable' => ['observation'],
                'done' => 'Listo: el traslado {reference} quedó rechazado.',
            ],
            'cancel_transfer' => [
                'enabled' => true,
                'kind' => 'cancel',
                'method' => 'POST',
                'path' => '/movements/cancel',
                'title' => 'Cancelar traslado',
                'confirm_label' => 'Cancelar',
                'fields' => ['movement_detail_id', 'observation'],
                'editable' => ['observation'],
                'done' => 'Listo: el traslado {reference} quedó cancelado.',
            ],
            'send_transfer' => [
                'enabled' => true,
                'kind' => 'send',
                'method' => 'POST',
                'path' => '/movements/save',
                'title' => 'Enviar traslado',
                'confirm_label' => 'Trasladar',
                'fields' => ['movement_id', 'destination_process_id', 'destination_detail_id', 'destination_reference', 'destination_destination', 'quantities', 'only_listed', 'redistributions'],
                'editable' => [],
                'done' => 'Listo: el traslado {reference} quedó enviado a {destination}.',
            ],
            // Turnos del líder: Blessi manda nombres (proceso) y fechas AAAA-MM-DD, nunca ids; Kanri busca el proceso entre los asignados
            // y el turno por proceso + fecha (+ hora de inicio si hay varios) y guarda la ruta ya resuelta en el ticket. «Desactivar» es la
            // palabra de la pantalla. Las de programación siguen apagadas hasta su etapa.
            'create_shift' => [
                'enabled' => true,
                'kind' => 'create',
                'method' => 'POST',
                'path' => '/productivity/store',
                'title' => 'Crear turno',
                'confirm_label' => 'Crear',
                'fields' => ['process', 'date', 'start_time', 'end_time', 'hourly_goal'],
                'editable' => [],
                'done' => 'Listo: el turno de {process} del {date} quedó creado.',
            ],
            'update_shift' => [
                'enabled' => true,
                'kind' => 'update',
                'method' => 'PUT',
                'path' => '/productivity/update/{id}',
                'title' => 'Ajustar turno',
                'confirm_label' => 'Ajustar',
                'fields' => ['process', 'date', 'start_time', 'new_date', 'new_start_time', 'new_end_time', 'hourly_goal'],
                'editable' => [],
                'done' => 'Listo: el turno de {process} del {date} quedó ajustado.',
            ],
            'delete_shift' => [
                'enabled' => true,
                'kind' => 'deactivate',
                'method' => 'DELETE',
                'path' => '/productivity/delete/{id}',
                'title' => 'Desactivar turno',
                'confirm_label' => 'Desactivar',
                'fields' => ['process', 'date', 'start_time'],
                'editable' => [],
                'done' => 'Listo: el turno de {process} del {date} quedó desactivado.',
            ],
            // Gestión de producción: Blessi manda el lote (referencia con su corte), el proceso por nombre y la fecha; Kanri resuelve el lote y
            // arma el cuerpo de POST /management/production/save con solo el detalle de ese proceso. Programar y reprogramar son la misma acción.
            'schedule_lot' => [
                'enabled' => true,
                'kind' => 'lot_schedule',
                'permission' => 'management.production.save',
                'method' => 'POST',
                'path' => '/management/production/save',
                'title' => 'Programar lote',
                'confirm_label' => 'Programar',
                'fields' => ['reference', 'production_order_id', 'process', 'date'],
                'editable' => [],
                'done' => '',
            ],
            'unschedule_lot' => [
                'enabled' => true,
                'kind' => 'lot_unschedule',
                'permission' => 'management.production.save',
                'method' => 'POST',
                'path' => '/management/production/save',
                'title' => 'Quitar fecha',
                'confirm_label' => 'Quitar fecha',
                'fields' => ['reference', 'production_order_id', 'process'],
                'editable' => [],
                'done' => '',
            ],
            // Aprobar un lote (Pendiente → Aprobado): la misma ruta, con solo el id y el estado.
            'approve_lot' => [
                'enabled' => true,
                'kind' => 'lot_approve',
                'permission' => 'management.production.save',
                'method' => 'POST',
                'path' => '/management/production/save',
                'title' => 'Aprobar lote',
                'confirm_label' => 'Aprobar',
                'fields' => ['reference', 'production_order_id'],
                'editable' => [],
                'done' => '',
            ],
            'schedule_lots' => [
                'enabled' => false,
                'kind' => 'schedule',
                'method' => 'POST',
                'path' => '/productivity/details/schedule/{productivity_id}',
                'title' => 'Programar lotes',
                'confirm_label' => 'Programar',
                'fields' => ['process', 'date', 'start_time', 'lots', 'removed_lots'],
                'editable' => [],
                'done' => 'Listo: la programación del turno quedó guardada.',
            ],
            'add_work' => [
                'enabled' => false,
                'kind' => 'work',
                'method' => 'POST',
                'path' => '/productivity/details/store',
                'title' => 'Agregar trabajo',
                'confirm_label' => 'Agregar',
                'fields' => ['process', 'date', 'start_time', 'workstation', 'lot', 'start', 'employees', 'units', 'multiplier', 'end'],
                'editable' => [],
                'done' => 'Listo: el trabajo quedó agregado al turno.',
            ],
            'update_work' => [
                'enabled' => false,
                'kind' => 'work',
                'method' => 'PUT',
                'path' => '/productivity/details/update/{id}',
                'title' => 'Cambiar trabajo',
                'confirm_label' => 'Cambiar',
                'fields' => ['process', 'date', 'start_time', 'workstation', 'lot', 'start', 'employees', 'units', 'multiplier', 'end'],
                'editable' => [],
                'done' => 'Listo: el trabajo quedó cambiado.',
            ],
            'remove_work' => [
                'enabled' => false,
                'kind' => 'work',
                'method' => 'DELETE',
                'path' => '/productivity/details/delete/{id}',
                'title' => 'Retirar trabajo',
                'confirm_label' => 'Retirar',
                'fields' => ['process', 'date', 'start_time', 'workstation', 'lot'],
                'editable' => [],
                'done' => 'Listo: el trabajo quedó retirado del turno.',
            ],
        ],
    ],

    // Precios por millón de tokens (USD) para estimar el costo en el log `assistant`.
    'prices' => [
        'claude-sonnet-5-5' => ['in' => 2.00, 'out' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'claude-haiku-5-5' => ['in' => 0.10, 'out' => 0.50, 'cache_read' => 0.01, 'cache_write' => 0.125],
    ],
];
