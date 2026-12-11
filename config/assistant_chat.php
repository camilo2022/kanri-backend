<?php

return [
    'model' => env('ASSISTANT_CHAT_MODEL', 'claude-sonnet-5-5'),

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
    'max_tokens' => 8000,

    // Segundos máximos que se espera a la API de Claude en cada llamada del turno.
    'timeout_seconds' => 60,

    // Cola de los turnos de Blessi (worker propio, separado de `notification`), tiempo máximo del job (menor que el
    // retry_after de la cola) y vida del bloqueo de una respuesta a la vez por persona (un poco más que el job).
    'queue' => 'assistant',
    'job_timeout_seconds' => 75,
    'lock_seconds' => 100,

    'messages_per_day' => (int) env('ASSISTANT_CHAT_MESSAGES_PER_DAY', 50),
    'timezone' => 'America/Bogota',
    'max_rows' => 50,
    'run_ttl_minutes' => 10,

    // Tablas en pantalla: filas máximas de una tabla, tablas máximas por respuesta, filas de muestra que recibe Claude y
    // minutos que se conservan las filas en el servidor (la consulta queda guardada y se vuelve a ejecutar al vencer).
    'table_max_rows' => 5000,
    'table_max_per_answer' => 3,
    'table_sample_rows' => 20,
    'table_minutes' => 20,

    // Enlaces a documentos y fotos (herramienta get_link): máximo por respuesta.
    'link_max_per_answer' => 6,

    // Imágenes que la persona adjunta: máximo por mensaje, tamaño en KB, modelo fijo cuando el mensaje lleva imagen (debe estar en
    // `prices`) y minutos después de los cuales la limpieza programada borra los archivos temporales que quedaron de más.
    'image_max_count' => 3,
    'image_max_kb' => 5120,
    'image_model' => env('ASSISTANT_CHAT_IMAGE_MODEL', 'claude-sonnet-5-5'),
    'temp_clean_minutes' => 60,

    // Precios por millón de tokens (USD) para estimar el costo en el log `ai`.
    'prices' => [
        'claude-sonnet-5-5' => ['in' => 2.00, 'out' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'claude-haiku-5-5' => ['in' => 0.10, 'out' => 0.50, 'cache_read' => 0.01, 'cache_write' => 0.125],
    ],
];
