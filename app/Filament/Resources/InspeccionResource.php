<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InspeccionResource\Pages;
use App\Filament\Resources\InspeccionResource\RelationManagers;
use App\Models\Inspeccion;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class InspeccionResource extends Resource
{
    protected static ?string $model = Inspeccion::class;

    protected static ?string $navigationGroup = 'Operación del Taller';
    protected static ?string $modelLabel = 'Inspección';
    protected static ?string $pluralModelLabel = 'Inspecciones';
    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass-circle';
    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        // Sin excepciones. Todos los usuarios (incluyéndote) solo ven los datos de su propio taller.
        return parent::getEloquentQuery()->where('taller_id', auth()->user()->taller_id);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                \Filament\Forms\Components\Hidden::make('taller_id')
                    ->default(auth()->user()->taller_id),

                // ENCABEZADO
                \Filament\Forms\Components\Select::make('orden_servicio_id')
                    ->label('Folio de Orden de Servicio')
                    ->relationship(
                        name: 'ordenServicio',
                        titleAttribute: 'folio',
                        modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query
                            ->with('vehiculo.cliente')
                            ->doesntHave('inspecciones')
                            ->latest('id')
                    )
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\OrdenServicio $record) => "Folio: {$record->folio} - " . ($record->vehiculo ? $record->vehiculo->placas : 'Sin placas') . ($record->vehiculo && $record->vehiculo->cliente ? " - {$record->vehiculo->cliente->nombre}" : ''))
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search) {
                        $cleanSearch = \Illuminate\Support\Str::ascii($search);

                        return \App\Models\OrdenServicio::with('vehiculo.cliente')
                            ->doesntHave('inspecciones')
                            ->where(function ($query) use ($cleanSearch) {
                                $query->where('folio', 'ilike', "%{$cleanSearch}%")
                                    ->orWhereHas('vehiculo', function ($q) use ($cleanSearch) {
                                        $q->where('placas', 'ilike', "%{$cleanSearch}%")
                                            ->orWhereHas('cliente', fn ($q2) => $q2->where('nombre', 'ilike', "%{$cleanSearch}%"));
                                    });
                            })
                            ->latest('id')
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn ($record) => [
                                $record->id => "Folio: {$record->folio} - " . ($record->vehiculo ? $record->vehiculo->placas : 'Sin placas') . ($record->vehiculo && $record->vehiculo->cliente ? " - {$record->vehiculo->cliente->nombre}" : '')
                            ])
                            ->toArray();
                    })
                    ->preload()
                    ->required()
                    ->unique(table: 'inspecciones', column: 'orden_servicio_id', ignoreRecord: true)
                    ->validationMessages([
                        'unique' => 'Bloqueo: Esta orden de servicio ya cuenta con una inspección registrada.',
                    ])
                    ->columnSpanFull(),

                // TABS DE REVISIÓN
                \Filament\Forms\Components\Tabs::make('Inspeccion Completa')
                    ->tabs([

                        // TAB 1: PUNTOS DE REVISIÓN (Los 19 puntos exactos)
                        \Filament\Forms\Components\Tabs\Tab::make('Puntos de Revisión')
                            ->icon('heroicon-o-clipboard-document-check')
                            ->schema([
                                \Filament\Forms\Components\Fieldset::make('Estado Visual y Fluidos (Verde = OK, Amarillo = Futuro, Rojo = Urgente)')
                                    ->schema([
                                        self::makeSemaforo('lavaparabrisas', 'Fluido lavaparabrisas'),
                                        self::makeSemaforo('transmision', 'Fluido de transmisión automática'),
                                        self::makeSemaforo('frenos', 'Líquido de frenos'),
                                        self::makeSemaforo('direccion', 'Líquido de dirección hidráulica'),
                                        self::makeSemaforo('anticongelante', 'Anticongelante'),
                                        self::makeSemaforo('transeje_embrague', 'Transeje / Caja transf. / Fluido embrague'),
                                        self::makeSemaforo('parabrisas', 'Cuarteaduras en el parabrisas'),
                                        self::makeSemaforo('luces_claxon', 'Claxon y luces int/ext'),
                                        self::makeSemaforo('aspersor_limpiadores', 'Aspersor lavaparabrisas y limpiadores'),
                                        self::makeSemaforo('enfriamiento', 'Sistema de enfriamiento (Fugas/daños)'),
                                        self::makeSemaforo('fugas_aceite', 'Fugas de aceite y/o fluidos'),
                                        self::makeSemaforo('cubrepolvos', 'Cubrepolvos de las flechas'),
                                        self::makeSemaforo('escape', 'Sistema de escape (fugas, daños)'),
                                        self::makeSemaforo('bandas', 'Bandas'),
                                        self::makeSemaforo('direccion_articulaciones', 'Dirección, articulaciones y baleros'),
                                        self::makeSemaforo('suspension', 'Suspensión y amortiguadores'),
                                        self::makeSemaforo('lineas_frenos', 'Líneas y mangueras de frenos'),
                                        self::makeSemaforo('terminales_bateria', 'Terminales del acumulador'),
                                        self::makeSemaforo('embrague', 'Funcionamiento del embrague'),
                                    ])->columns(2),

                                \Filament\Forms\Components\Textarea::make('observaciones_puntos')
                                    ->label('Observaciones generales de la revisión')
                                    ->columnSpanFull(),
                            ]),

                        // TAB 2: LLANTAS Y BALATAS
                        \Filament\Forms\Components\Tabs\Tab::make('Llantas y Balatas')
                            ->icon('heroicon-o-lifebuoy')
                            ->schema([
                                \Filament\Forms\Components\Section::make('Presión y Vida de Llantas')
                                    ->schema([
                                        self::makeLlantaForm('di', 'Delantera Izquierda'),
                                        self::makeLlantaForm('dd', 'Delantera Derecha'),
                                        self::makeLlantaForm('ti', 'Trasera Izquierda'),
                                        self::makeLlantaForm('td', 'Trasera Derecha'),
                                    ])->columns(2),

                                \Filament\Forms\Components\Section::make('Grosor de Balatas (Frenos)')
                                    ->schema([
                                        self::makeBalataForm('di', 'Delantera Izquierda'),
                                        self::makeBalataForm('dd', 'Delantera Derecha'),
                                        self::makeBalataForm('ti', 'Trasera Izquierda'),
                                        self::makeBalataForm('td', 'Trasera Derecha'),
                                    ])->columns(2),
                            ]),

                        // TAB 3: ADICIONALES Y BATERÍA
                        \Filament\Forms\Components\Tabs\Tab::make('Adicionales y Batería')
                            ->icon('heroicon-o-bolt')
                            ->schema([
                                \Filament\Forms\Components\Section::make('Estado del Acumulador (Batería)')
                                    ->schema([
                                        \Filament\Forms\Components\ToggleButtons::make('bateria.estado')
                                            ->label('Estado Visual')
                                            ->options(['bien' => 'Bien', 'mal' => 'Mal'])
                                            ->colors(['bien' => 'success', 'mal' => 'danger'])
                                            ->inline(),
                                        \Filament\Forms\Components\TextInput::make('bateria.amperaje')
                                            ->label('Amperaje en frío (CCA)')
                                            ->numeric()->suffix('CCA'),
                                    ])->columns(2),

                                \Filament\Forms\Components\Section::make('Servicios Adicionales Recomendados')
                                    ->schema([
                                        \Filament\Forms\Components\Grid::make(4)->schema([
                                            \Filament\Forms\Components\Toggle::make('adicionales.rotacion')->label('Rotación de llantas')->inline(false),
                                            \Filament\Forms\Components\Toggle::make('adicionales.filtro_aire')->label('Filtro de aire')->inline(false),
                                            \Filament\Forms\Components\Toggle::make('adicionales.plumas')->label('Plumas limpiadores')->inline(false),
                                            \Filament\Forms\Components\Toggle::make('adicionales.reparacion_llanta')->label('Reparación de llanta')->inline(false),
                                            \Filament\Forms\Components\Toggle::make('adicionales.frenos')->label('Revisión Frenos')->inline(false),
                                        ]),

                                        // Campos para especificar detalles
                                        \Filament\Forms\Components\Grid::make(3)->schema([
                                            \Filament\Forms\Components\TextInput::make('adicionales.fugas_especificar')->label('Especificar Fugas de aceite/fluidos'),
                                            \Filament\Forms\Components\TextInput::make('adicionales.frenos_especificar')->label('Especificar tipo de frenos a reparar'),
                                            \Filament\Forms\Components\TextInput::make('adicionales.otros')->label('Otros servicios recomendados'),
                                        ]),
                                    ]),
                            ]),


                        // TAB 4: EVIDENCIA FOTOGRÁFICA
                        \Filament\Forms\Components\Tabs\Tab::make('Evidencia Fotográfica')
                            ->icon('heroicon-o-camera')
                            ->schema([
                                \Filament\Forms\Components\Repeater::make('evidencia_fotografica')
                                    ->hiddenLabel()
                                    ->schema([
                                        \Filament\Forms\Components\FileUpload::make('foto')
                                            ->label('Fotografía')
                                            ->image()
                                            ->imageEditor()
                                            ->disk('s3')
                                            ->visibility('public')
                                            ->moveFiles()
                                            ->directory(function (?\App\Models\Inspeccion $record, \Filament\Forms\Get $get) {
                                                // Si el registro ya existe (al editar)
                                                if ($record && $record->ordenServicio) {
                                                    return "evidencia_ordenes/{$record->ordenServicio->folio}";
                                                }
                                                // Si es una nueva inspección, atrapamos el ID de la orden desde el select
                                                $ordenId = $get('../../orden_servicio_id');
                                                if ($ordenId) {
                                                    $orden = \App\Models\OrdenServicio::find($ordenId);
                                                    if ($orden) return "evidencia_ordenes/{$orden->folio}";
                                                }
                                                return "evidencia_ordenes/sin_asignar";
                                            })
                                            ->getUploadedFileNameForStorageUsing(
                                                function (\Illuminate\Http\UploadedFile $file, ?\App\Models\Inspeccion $record, \Filament\Forms\Get $get) {
                                                    $extension = $file->getClientOriginalExtension();
                                                    $timestamp = uniqid();

                                                    $folio = 'sin_asignar';
                                                    if ($record && $record->ordenServicio) {
                                                        $folio = $record->ordenServicio->folio;
                                                    } else {
                                                        $ordenId = $get('../../orden_servicio_id');
                                                        if ($ordenId) {
                                                            $orden = \App\Models\OrdenServicio::find($ordenId);
                                                            if ($orden) $folio = $orden->folio;
                                                        }
                                                    }

                                                    return "evidencia_{$folio}_{$timestamp}.{$extension}";
                                                }
                                            )
                                            ->imageResizeMode('cover')
                                            ->imageResizeTargetWidth(1080)
                                            ->imageResizeTargetHeight(1080)
                                            ->required()
                                            ->columnSpan(2),

                                        \Filament\Forms\Components\TextInput::make('observacion')
                                            ->label('Observación (Opcional)')
                                            ->placeholder('Ej. Banda de tiempo desgastada')
                                            ->maxLength(255)
                                            ->columnSpan(2),
                                    ])
                                    ->columns(2)
                                    ->addActionLabel('Añadir Fotografía')
                                    ->maxItems(5)
                                    ->grid(2)
                                    ->columnSpanFull(),
                            ]),

                    ])->columnSpanFull(),

                // FIRMA DEL CLIENTE
                \Filament\Forms\Components\Section::make('Firma de Conformidad')
                    ->schema([
                        \Saade\FilamentAutograph\Forms\Components\SignaturePad::make('firma')
                            ->label('Firma del Cliente')
                            ->dotSize(2.0)
                            ->lineMinWidth(1.0)
                            ->lineMaxWidth(2.5)
                            ->clearable()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    // --- FUNCIONES AUXILIARES PARA NO REPETIR CÓDIGO ---
    private static function makeSemaforo($key, $label)
    {
        return \Filament\Forms\Components\ToggleButtons::make("check_puntos.{$key}")
            ->label($label)
            ->options(['verde' => 'OK', 'amarillo' => 'Atención Futura', 'rojo' => 'Urgente'])
            ->colors(['verde' => 'success', 'amarillo' => 'warning', 'rojo' => 'danger'])
            ->inline();
    }

    private static function makeLlantaForm($key, $label)
    {
        return \Filament\Forms\Components\Fieldset::make($label)
            ->schema([
                \Filament\Forms\Components\TextInput::make("llantas.{$key}.psi")
                    ->label('PSI')
                    ->numeric(),
                \Filament\Forms\Components\TextInput::make("llantas.{$key}.mm")
                    ->label('Prof. (mm)')
                    ->numeric(),
                \Filament\Forms\Components\Select::make("llantas.{$key}.estado")
                    ->label('Estado')
                    ->options([
                        'verde' => 'OK (>50%)',
                        'amarillo' => 'Regular (20-50%)',
                        'rojo' => 'Reemplazar (<20%)'
                    ])
                    ->native(false), // Le da un diseño desplegable premium
            ])
            ->columns(2)
            ->columnSpan(1);
    }

    private static function makeBalataForm($key, $label)
    {
        return \Filament\Forms\Components\Fieldset::make($label)
            ->schema([
                \Filament\Forms\Components\TextInput::make("balatas.{$key}.mm")
                    ->label('Grosor (mm)')
                    ->numeric(),
                \Filament\Forms\Components\Select::make("balatas.{$key}.estado")
                    ->label('Estado')
                    ->options([
                        'verde' => 'OK (>50%)',
                        'amarillo' => 'Regular (20-50%)',
                        'rojo' => 'Reemplazar (<20%)'
                    ])
                    ->native(false), // Le da un diseño desplegable premium
            ])
            ->columns(2)
            ->columnSpan(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('ordenServicio.folio')
                    ->label('Folio O.S.')
                    ->searchable()
                    ->weight('bold')
                    ->color('primary'),

// --- NUEVA COLUMNA CONCENTRADA ---
                \Filament\Tables\Columns\TextColumn::make('vehiculo_info')
                    ->label('Vehículo')
                    ->getStateUsing(function (\App\Models\Inspeccion $record) {
                        $vehiculo = $record->ordenServicio?->vehiculo;
                        if (!$vehiculo) return 'Sin datos';

                        return trim("{$vehiculo->marca} {$vehiculo->modelo} {$vehiculo->anio} - {$vehiculo->placas}");
                    })
                    // Agrega el color y el nombre del cliente en líneas separadas
                    ->description(function (\App\Models\Inspeccion $record) {
                        $vehiculo = $record->ordenServicio?->vehiculo;
                        if (!$vehiculo) return null;

                        $color = $vehiculo->color ?: 'Sin color';
                        $cliente = $vehiculo->cliente?->nombre ?: 'Sin cliente';

                        return new \Illuminate\Support\HtmlString("Color: {$color}<br>Cliente: {$cliente}");
                    })
                    ->searchable(query: function (\Illuminate\Database\Eloquent\Builder $query, string $search) {
                        // Buscador inteligente + Color + Cliente
                        $query->whereHas('ordenServicio.vehiculo', function ($q) use ($search) {
                            $q->where('marca', 'ilike', "%{$search}%")
                                ->orWhere('modelo', 'ilike', "%{$search}%")
                                ->orWhere('anio', 'ilike', "%{$search}%")
                                ->orWhere('placas', 'ilike', "%{$search}%")
                                ->orWhere('color', 'ilike', "%{$search}%") // Buscador por color agregado
                                ->orWhereHas('cliente', fn ($q2) => $q2->where('nombre', 'ilike', "%{$search}%"));
                        });
                    })
                    ->wrap(),

                // Columna que colapsa en móviles para evitar scroll horizontal
                \Filament\Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha Diagnóstico')
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable()
                    ->visibleFrom('md'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                //
            ])
            ->actions([
                // --- EL DROP (MENÚ DESPLEGABLE MINIMALISTA) ---
                \Filament\Tables\Actions\ActionGroup::make([

                    \Filament\Tables\Actions\EditAction::make(),

                    \Filament\Tables\Actions\Action::make('imprimir')
                        ->label('Reporte PDF')
                        ->icon('heroicon-o-document-chart-bar')
                        ->color('danger')
                        ->url(fn (\App\Models\Inspeccion $record) => route('inspeccion.imprimir', $record))
                        ->openUrlInNewTab(),

                    // Correo (solo si el cliente tiene correo); el botón de WhatsApp sigue igual
                    \App\Services\Correo\EnvioAlCliente::accion('inspeccion', 'Enviar inspección por correo', fn (\App\Models\Inspeccion $r) => $r->ordenServicio, fn (\App\Models\Inspeccion $r) => ! is_null($r->orden_servicio_id) && auth()->user()->hasRole(['Admin Taller', 'admin taller', 'super_admin'])),

                    // EL BOTÓN MÁGICO DE WHATSAPP PARA LA INSPECCIÓN
                    \Filament\Tables\Actions\Action::make('whatsapp')
                        ->label('WhatsApp')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        // Sustituimos hidden() por visible() para agregar la validación del rol
                        ->visible(fn (\App\Models\Inspeccion $record) =>
                            !is_null($record->orden_servicio_id) &&
                            auth()->user()->hasRole(['Admin Taller', 'admin taller', 'super_admin'])
                        )
                        ->url(function (\App\Models\Inspeccion $record) {
                            $orden = $record->ordenServicio;
                            $vehiculo = $orden->vehiculo;
                            $cliente = $vehiculo->cliente;
                            if (! $cliente) { return null; }
                            $taller = $orden->taller;

                            $telefono = preg_replace('/[^0-9]/', '', $cliente->telefono);
                            if (strlen($telefono) == 10) { $telefono = '52' . $telefono; }

                            $link = route('portal.status', $orden->token_url);
                            $nombreTaller = $taller ? $taller->nombre_comercial : 'Autonix';

                            $mensaje = "Hola *{$cliente->nombre}*, de parte de *{$nombreTaller}* 👨‍🔧.\n\nTe compartimos los resultados de la inspección técnica (Checklist de Calidad) de tu *{$vehiculo->marca} {$vehiculo->modelo}*.\n\nPuedes revisar el reporte detallado en tu Expediente Digital:\n👉 {$link}";

                            return 'https://api.whatsapp.com/send?phone=' . $telefono . '&text=' . urlencode($mensaje);
                        })
                        ->openUrlInNewTab(),

                    // --- BOTÓN PARA EVIDENCIA FOTOGRÁFICA ---
                    \Filament\Tables\Actions\Action::make('evidencia')
                        ->label('Fotos')
                        ->icon('heroicon-o-camera')
                        ->color('info')
                        ->modalHeading('Evidencia Fotográfica del Servicio')
                        ->modalDescription('Sube hasta 5 fotografías.')
                        ->modalWidth('3xl')
                        ->fillForm(fn (\App\Models\Inspeccion $record): array => [
                            'evidencia_fotografica' => $record->evidencia_fotografica,
                        ])
                        ->form([
                            \Filament\Forms\Components\Repeater::make('evidencia_fotografica')
                                ->hiddenLabel()
                                ->schema([
                                    \Filament\Forms\Components\FileUpload::make('foto')
                                        ->label('Fotografía')
                                        ->image()
                                        ->imageEditor()
                                        ->disk('s3')
                                        ->visibility('public')
                                        ->moveFiles()
                                        ->directory(function (\App\Models\Inspeccion $record) {
                                            $folio = $record->ordenServicio->folio;
                                            return "evidencia_ordenes/{$folio}";
                                        })
                                        ->getUploadedFileNameForStorageUsing(
                                            function (\Illuminate\Http\UploadedFile $file, \App\Models\Inspeccion $record) {
                                                $extension = $file->getClientOriginalExtension();
                                                $timestamp = uniqid();
                                                $folio = $record->ordenServicio->folio;
                                                return "evidencia_{$folio}_{$timestamp}.{$extension}";
                                            }
                                        )
                                        ->imageResizeMode('cover')
                                        ->imageResizeTargetWidth(1080)
                                        ->imageResizeTargetHeight(1080)
                                        ->required()
                                        ->columnSpan(2),

                                    \Filament\Forms\Components\TextInput::make('observacion')
                                        ->label('Observación (Opcional)')
                                        ->placeholder('Ej. Banda de tiempo desgastada')
                                        ->maxLength(255)
                                        ->columnSpan(2),
                                ])
                                ->columns(2)
                                ->addActionLabel('Añadir Fotografía')
                                ->maxItems(5)
                                ->grid(2)
                                ->columnSpanFull(),
                        ])


                        ->action(function (\App\Models\Inspeccion $record, array $data): void {
                            $viejasEvidencias = $record->evidencia_fotografica ?? [];
                            $nuevasEvidencias = $data['evidencia_fotografica'] ?? [];

                            $fotosViejas = collect($viejasEvidencias)->pluck('foto')->filter()->toArray();
                            $fotosNuevas = collect($nuevasEvidencias)->pluck('foto')->filter()->toArray();

                            $fotosABorrar = array_diff($fotosViejas, $fotosNuevas);

                            if (!empty($fotosABorrar)) {
                                \Illuminate\Support\Facades\Storage::disk('s3')->delete($fotosABorrar);
                            }

                            $record->update([
                                'evidencia_fotografica' => $nuevasEvidencias,
                            ]);

                            \Filament\Notifications\Notification::make()
                                ->title('Galería actualizada correctamente')
                                ->success()
                                ->send();
                        }),


                ])
                    ->label('Opciones')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->color('primary')
                    ->button(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInspeccions::route('/'),
            'create' => Pages\CreateInspeccion::route('/create'),
            'edit' => Pages\EditInspeccion::route('/{record}/edit'),
        ];
    }
}
