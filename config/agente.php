<?php

return [

    /*
    | Modelo de lenguaje del agente Radi (ADR 0010 punto 2): `fake` (solo
    | local/testing) | `anthropic` (requiere `anthropic.api_key`). Sin valor por
    | defecto: vacío o desconocido → Radi responde "aún no está disponible"
    | (falla cerrado).
    */
    'modelo' => env('AGENTE_MODELO'),

    // Adaptador Anthropic (ADR 0010 punto 11). Solo la key viene de `.env`;
    // el resto cambia por PR.
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),  // vacía → Radi no disponible
        'modelo' => 'claude-opus-5-5',          // exacto, sin sufijos
        'esfuerzo' => 'low',                    // output_config.effort (11.4)
        'max_tokens' => 16000,                  // incluye thinking adaptativo
        'timeout_s' => 25,                      // por intento (cliente Guzzle)
        'connect_timeout_s' => 5,
        'max_reintentos' => 1,                  // reintentos del SDK (11.7)
        'fallback_servidor' => true,            // fallbacks: "default" (beta, 11.6)
    ],

    // Prompt de sistema: resources/prompts/radi/sistema-{version}.md (cambio por PR).
    'prompt_version' => 'v2',

    // Llamadas al LLM por mensaje (RF-06.12).
    'max_iteraciones' => 5,

    // Llamadas a herramienta distintas por mensaje (las idénticas se
    // deduplican); al excederlo el turno cierra sin respuesta (RF-06.12).
    'max_llamadas_herramienta' => 8,

    // Plazo de reloj por turno (RF-06.16, ADR 0010 punto 12). Se revisa antes
    // de cada llamada al LLM y de cada herramienta; no interrumpe una en curso.
    // Invariante: plazo + operación más larga (52 s) + 30 ≤ timeout del job (300).
    'plazo_turno_s' => 210,

    'historial' => [
        'intercambios_max' => 5,   // RF-06.10
        'vigencia_min' => 60,      // RF-06.10 / RF-06.14
    ],

    'herramientas' => [
        'max_detalle' => 50,       // elementos de detalle por grupo
        'max_grupos' => 30,        // grupos (EPS) por resultado
    ],

    'zona_horaria' => 'America/Bogota',

    'mensajes' => [
        'fuera_de_alcance' => 'Soy Radi, el asistente de facturación y radicación de la IPS. Solo puedo ayudarte con el sistema clínico, la facturación y la radicación.',
        'cierre_clinico' => 'No puedo cerrar consultas ni folios: ese cierre corresponde al profesional de salud que atendió. Si quieres, te listo las consultas abiertas para que se las pidas.',
        'llm_no_disponible' => 'No pude procesar tu mensaje porque el servicio de IA no responde. Intenta de nuevo en unos minutos.',
        'fuente_no_disponible' => 'No pude consultar ihcehub en este momento. Intenta de nuevo en unos minutos.',
        'sin_respuesta' => 'No pude completar tu consulta con la información disponible. Intenta formularla de otra manera.',
        'medio_no_disponible' => 'Por ahora solo proceso mensajes de texto.',
        'plazo_agotado' => 'Tu consulta tardó más de lo permitido y la detuve sin darte datos incompletos. Intenta de nuevo en unos minutos.',
    ],

];
