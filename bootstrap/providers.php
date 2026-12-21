<?php

use App\Providers\AgenteServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\CanalServiceProvider;
use App\Providers\SistemaFuenteServiceProvider;

return [
    AppServiceProvider::class,
    SistemaFuenteServiceProvider::class,
    CanalServiceProvider::class,
    AgenteServiceProvider::class,
];
