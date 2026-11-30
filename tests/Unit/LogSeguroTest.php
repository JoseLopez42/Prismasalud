<?php

namespace Tests\Unit;

use App\Support\LogSeguro;
use PHPUnit\Framework\TestCase;

class LogSeguroTest extends TestCase
{
    public function test_limpia_correo_dentro_del_texto(): void
    {
        $this->assertSame(
            'Mailbox not found: [correo oculto]',
            LogSeguro::limpiar('Mailbox not found: paciente@gmail.com')
        );
    }
}
