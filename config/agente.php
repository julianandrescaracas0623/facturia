<?php

return [

    /*
    | Modelo de lenguaje del agente Radi (ADR 0010 punto 2): `fake` (solo
    | local/testing) | `anthropic` (T3). Sin valor por defecto: vacío o
    | desconocido → Radi responde "aún no está disponible" (falla cerrado).
    */
    'modelo' => env('AGENTE_MODELO'),

    // Prompt de sistema: resources/prompts/radi/sistema-{version}.md (cambio por PR).
    'prompt_version' => 'v1',

    // Llamadas al LLM por mensaje (RF-06.12).
    'max_iteraciones' => 5,

    // Llamadas a herramienta distintas por mensaje (las idénticas se
    // deduplican); al excederlo el turno cierra sin respuesta (RF-06.12).
    'max_llamadas_herramienta' => 8,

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
    ],

];
