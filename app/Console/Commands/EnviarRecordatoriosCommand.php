<?php

namespace App\Console\Commands;

use App\Services\Recordatorios\EnviarRecordatoriosWhatsApp;
use Illuminate\Console\Command;

class EnviarRecordatoriosCommand extends Command
{
    protected $signature = 'recordatorios:enviar';

    protected $description = 'Envía por WhatsApp (Zernio) los próximos servicios que vencen pronto';

    public function handle(EnviarRecordatoriosWhatsApp $servicio): int
    {
        $r = $servicio->run();

        $this->info("Enviados: {$r['enviados']} · Omitidos: {$r['omitidos']} · Tope: {$r['topados']} · Fallidos: {$r['fallidos']}");

        return self::SUCCESS;
    }
}
