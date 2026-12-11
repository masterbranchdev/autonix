<?php

use Illuminate\Support\Facades\Route;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Transaccion;
use Illuminate\Http\Request;

//Route::view('/', 'welcome');
Route::view('/', 'welcome')->name('inicio');
//Route::view('dashboard', 'dashboard')
//    ->middleware(['auth', 'verified'])
//    ->name('dashboard');
//
//Route::view('profile', 'profile')
//    ->middleware(['auth'])
//    ->name('profile');

// --- RUTAS DE AUTONIX SAAS ---
// Ruta para imprimir la Orden de Servicio en PDF/Web
Route::get('/orden-servicio/{orden}/imprimir', function (\App\Models\OrdenServicio $orden) {
    if (auth()->user()->email !== 'admin@autonix.com.mx' && $orden->taller_id !== auth()->user()->taller_id) {
        abort(403, 'No tienes permiso para ver esta orden de servicio.');
    }
    return view('impresion.orden', ['orden' => $orden]);
})->middleware(['auth'])->name('orden.imprimir');



Route::get('/inspeccion/{inspeccion}/imprimir', function (\App\Models\Inspeccion $inspeccion) {
    $inspeccion->load('ordenServicio.vehiculo.cliente', 'ordenServicio.taller');

    if (auth()->user()->email !== 'admin@autonix.com.mx' && optional($inspeccion->ordenServicio)->taller_id !== auth()->user()->taller_id) {
        abort(403, 'No tienes permiso para ver esta inspección.');
    }

    return view('impresion.inspeccion', compact('inspeccion'));
})->name('inspeccion.imprimir')->middleware('auth');



Route::get('/cotizacion/{cotizacion}/imprimir', function (App\Models\Cotizacion $cotizacion) {
    $cotizacion->load('items', 'ordenServicio.vehiculo.cliente', 'ordenServicio.taller');

    if (auth()->user()->email !== 'admin@autonix.com.mx' && $cotizacion->taller_id !== auth()->user()->taller_id) {
        abort(403, 'No tienes permiso para ver esta cotización.');
    }

    return view('impresion.cotizacion', compact('cotizacion'));
})->name('cotizacion.imprimir')->middleware('auth');


Route::get('/status/{token}', function ($token) {
    $orden = \App\Models\OrdenServicio::where('token_url', $token)
        ->with([
            'vehiculo.cliente',
            'taller',
            'inspecciones',
            'cotizaciones' => function($query) {
                $query->whereIn('estatus', ['Enviada', 'Aprobada']);
            },
            // Cargamos el historial de tooooodas las órdenes previas de ese auto
            // (con sus inspecciones, para evitar una query extra por cada una en la vista)
            'vehiculo.ordenesServicio' => function($query) {
                $query->orderBy('created_at', 'desc')->with('inspecciones');
            }
        ])
        ->firstOrFail();

    if (is_null($orden->visto_por_cliente_at)) {
        $orden->visto_por_cliente_at = now();
        $orden->save();
    }

    return view('portal.status', compact('orden'));
})->name('portal.status');


// Ruta para ver/imprimir la Orden de Ingreso
Route::get('/status/{token}/orden-pdf', function ($token) {
    $orden = \App\Models\OrdenServicio::where('token_url', $token)
        ->with('vehiculo.cliente', 'taller')
        ->firstOrFail();

    // Retornamos la vista directa al navegador (con soporte total de Flexbox y Grid)
    return view('pdf.orden', compact('orden'));
})->name('portal.orden.pdf');

// Ruta para ver/imprimir una Cotización específica
Route::get('/status/{token}/cotizacion-pdf/{id}', function ($token, $id) {
    $orden = \App\Models\OrdenServicio::where('token_url', $token)->firstOrFail();
    $cotizacion = $orden->cotizaciones()->where('id', $id)->firstOrFail();

    return view('pdf.cotizacion', compact('orden', 'cotizacion'));
})->name('portal.cotizacion.pdf');

// Ruta para ver/imprimir la Hoja de Inspección
Route::get('/status/{token}/inspeccion-pdf', function ($token) {
    $orden = \App\Models\OrdenServicio::where('token_url', $token)->firstOrFail();
    $inspeccion = $orden->inspecciones()->latest()->firstOrFail();

    return view('pdf.inspeccion', compact('inspeccion'));
})->name('portal.inspeccion.pdf');




// RUTA PARA EXPORTAR CORTE DE CAJA (PDF O EXCEL)
Route::get('/finanzas/corte', function (Request $request) {
    $tallerId = auth()->user()->taller_id;

    // Recibimos los parámetros exactos que envía el modal de Filament
    $inicio = $request->desde;
    $fin = $request->hasta;
    $formato = $request->formato;

    // Obtenemos las transacciones del periodo
    $transacciones = Transaccion::where('taller_id', auth()->user()->taller_id)
        ->with('cotizacion') // Optimización para no saturar la base de datos
        ->whereBetween('fecha', [$request->desde, $request->hasta])
        ->orderBy('fecha', 'desc') // Ordena por fecha más reciente
        ->orderBy('id', 'desc')    // Desempata poniendo el cobro más reciente primero
        ->get();

    $ingresos = $transacciones->where('tipo', 'Ingreso')->sum('monto');
    $egresos = $transacciones->where('tipo', 'Egreso')->sum('monto');
    $balance = $ingresos - $egresos;

// 1. SI PIDIÓ EXCEL (CSV Nativo)
    if ($formato === 'excel') {
        return response()->streamDownload(function () use ($transacciones) {
            $file = fopen('php://output', 'w');

            // Truco maestro: Agregar BOM UTF-8 para que Excel lea los acentos y "ñ" perfectamente
            fputs($file, "\xEF\xBB\xBF");

            // Añadimos las nuevas columnas financieras al final
            fputcsv($file, ['Fecha', 'Tipo', 'Concepto', 'Metodo de Pago', 'Referencia', 'Requiere Factura', 'Estatus Factura', 'Abono / Monto', 'Total Cotizacion', 'Restante']);

            // Filas
            foreach ($transacciones as $t) {
                $fechaSegura = \Carbon\Carbon::parse($t->fecha)->format('Y-m-d');

                // Lógica de cálculo de saldos
                $totalCotizacion = '-';
                $restante = '-';

                if ($t->cotizacion) {
                    $totalCotizacion = $t->cotizacion->total;
                    $pagado = \App\Models\Transaccion::where('cotizacion_id', $t->cotizacion_id)->sum('monto');
                    $saldoRestante = $t->cotizacion->total - $pagado;
                    $restante = max(0, $saldoRestante); // Evita números negativos
                }

                fputcsv($file, [
                    $fechaSegura,
                    $t->tipo,
                    $t->concepto,
                    $t->metodo_pago,
                    $t->referencia ?? 'N/A',
                    $t->requiere_factura ? 'SÍ' : 'NO',
                    $t->estado_factura ?? 'No Facturado',
                    $t->monto,
                    $totalCotizacion,
                    $restante
                ]);
            }
            fclose($file);
        }, "Corte_Caja_{$inicio}_al_{$fin}.csv");
    }

    // 2. SI PIDIÓ REPORTE PDF PRO
    $taller = \App\Models\Taller::find($tallerId);
    $pdf = Pdf::loadView('portal.corte_pdf', compact('transacciones', 'ingresos', 'egresos', 'balance', 'inicio', 'fin', 'taller'));
    return $pdf->download("Corte_Ejecutivo_{$inicio}.pdf");

// ACTUALIZAMOS EL NOMBRE PARA QUE HAGA MATCH CON FILAMENT
})->name('transacciones.exportar')->middleware('auth');

// -----------------------------


// RUTA PARA DESCARGAR PDF AL VUELO
Route::get('/factura/{transaccion}/pdf', function(Transaccion $transaccion) {
    if (empty($transaccion->factura_id)) abort(404, 'Factura no encontrada');

    $taller = $transaccion->taller;
    $apiKey = $taller->facturacion_produccion ? $taller->facturapi_key_live : $taller->facturapi_key_test;
    $tenantKey = $taller->facturacion_produccion ? $taller->fiscalapi_tenant_live : $taller->fiscalapi_tenant_test;
    $baseUrl = $taller->facturacion_produccion ? 'https://live.fiscalapi.com' : 'https://test.fiscalapi.com';

    $response = Http::withHeaders(['X-API-KEY' => $apiKey, 'X-TENANT-KEY' => $tenantKey])
        ->post("{$baseUrl}/api/v4/invoices/pdf", ['invoiceId' => $transaccion->factura_id]);

    // --- RAYOS X: Si Fiscal API falla, mostramos el error exacto ---
    if (!$response->successful()) {
        dd('Fallo al pedir PDF a Fiscal API', 'Status HTTP: ' . $response->status(), 'Respuesta:', $response->json(), 'ID que intentaste enviar:', $transaccion->factura_id);
    }

    if($base64 = $response->json('data.base64File')) {
        return response()->streamDownload(function () use ($base64) {
            echo base64_decode($base64);
        }, "Factura_Autonix_{$transaccion->id}.pdf", ['Content-Type' => 'application/pdf']);
    }

    abort(500, 'El servidor de Fiscal API respondió bien pero no devolvió el archivo en Base64.');
})->name('descargar.factura.pdf');

// RUTA PARA DESCARGAR XML AL VUELO
Route::get('/factura/{transaccion}/xml', function(Transaccion $transaccion) {
    if (empty($transaccion->factura_id)) abort(404, 'Factura no encontrada');

    $taller = $transaccion->taller;
    $apiKey = $taller->facturacion_produccion ? $taller->facturapi_key_live : $taller->facturapi_key_test;
    $tenantKey = $taller->facturacion_produccion ? $taller->fiscalapi_tenant_live : $taller->fiscalapi_tenant_test;
    $baseUrl = $taller->facturacion_produccion ? 'https://live.fiscalapi.com' : 'https://test.fiscalapi.com';

    $response = Http::withHeaders(['X-API-KEY' => $apiKey, 'X-TENANT-KEY' => $tenantKey])
        ->get("{$baseUrl}/api/v4/invoices/{$transaccion->factura_id}/xml");

    // --- RAYOS X: Si Fiscal API falla, mostramos el error exacto ---
    if (!$response->successful()) {
        dd('Fallo al pedir XML a Fiscal API', 'Status HTTP: ' . $response->status(), 'Respuesta:', $response->json(), 'ID que intentaste enviar:', $transaccion->factura_id);
    }

    if($base64 = $response->json('data.base64File')) {
        return response()->streamDownload(function () use ($base64) {
            echo base64_decode($base64);
        }, "Factura_Autonix_{$transaccion->id}.xml", ['Content-Type' => 'text/xml']);
    }

    abort(500, 'El servidor de Fiscal API respondió bien pero no devolvió el archivo en Base64.');
})->name('descargar.factura.xml');

// Sticker de próximo servicio (para el parabrisas), PDF 9x14 cm
Route::get('/recordatorios/{recordatorio}/sticker', function (\App\Models\Recordatorio $recordatorio) {
    if (auth()->user()->email !== 'admin@autonix.com.mx' && $recordatorio->taller_id !== auth()->user()->taller_id) {
        abort(403, 'No tienes permiso para ver este recordatorio.');
    }

    $recordatorio->load(['ordenServicio', 'taller']);

    return Pdf::loadView('pdf.sticker', ['recordatorio' => $recordatorio, 'taller' => $recordatorio->taller])
        ->stream("sticker-proximo-servicio-{$recordatorio->id}.pdf");
})->middleware(['auth'])->name('recordatorio.sticker');

Route::post('/webhooks/zernio', \App\Http\Controllers\ZernioWebhookController::class)->name('webhooks.zernio');

//require __DIR__.'/auth.php';

// Sitio público de cada taller en su subdominio: {slug}.{dominio} (solo se sirve si el taller lo tiene habilitado y publicado)
Route::domain('{slug}.'.config('sitio.dominio'))
    ->where(['slug' => '[a-z0-9-]+'])
    ->group(function () {
        // Enlace firmado del correo de la cita: verifica el correo del visitante
        Route::get('/cita/{cita}/correo', [\App\Http\Controllers\SitioController::class, 'verificarCorreo'])
            ->middleware(['signed', 'throttle:30,1'])
            ->name('sitio.correo');

        Route::get('/', [\App\Http\Controllers\SitioController::class, 'show'])
            ->middleware('throttle:60,1')
            ->name('sitio.show');
    });

// Compatibilidad con la nomenclatura anterior (/t/{slug}): enlaces ya compartidos o correos ya enviados.
Route::get('/t/cita/{cita}/correo', [\App\Http\Controllers\SitioController::class, 'verificarCorreo'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('sitio.correo.legacy');

Route::get('/t/{slug}', [\App\Http\Controllers\SitioController::class, 'redirigir'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:60,1')
    ->name('sitio.legacy');
