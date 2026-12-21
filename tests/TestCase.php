<?php

namespace Tests;

use App\Infrastructure\Llm\ClienteAnthropicFactory;
use GuzzleHttp\HandlerStack;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Red cero (ADR 0010 11.8 bis punto 8): cualquier solicitud al proveedor
        // lanza. AnthropicFake y religarAnthropic ligan su propia fábrica encima.
        $this->app->instance(ClienteAnthropicFactory::class, new ClienteAnthropicFactory(
            HandlerStack::create(static function (): never {
                throw new LogicException('Red prohibida en pruebas');
            }),
        ));
    }
}
