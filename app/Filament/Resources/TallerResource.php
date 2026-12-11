<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TallerResource\Pages;
use App\Models\Taller;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TallerResource extends Resource
{
    protected static ?string $model = Taller::class;

    // --- DISEÑO SAAS DEL MENÚ ---
    protected static ?string $navigationGroup = '🚀 Autonix SaaS';
    protected static ?string $navigationLabel = 'Gestión de Talleres';
    protected static ?string $modelLabel = 'Taller Cliente';
    protected static ?string $pluralModelLabel = 'Talleres Clientes';
    protected static ?string $navigationIcon = 'heroicon-o-server-stack';

// CANDADO MAESTRO: Solo el super administrador de Autonix puede ver esto
    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('super_admin');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // SECCIÓN 1: DATOS DEL TALLER
                Forms\Components\Section::make('Información Comercial')
                    ->schema([
                        Forms\Components\TextInput::make('nombre_comercial')
                            ->required()
                            ->maxLength(255)
                            // --- CANDADO DE SEGURIDAD SAAS ---
                            ->notRegex('/autonix/i')
                            ->validationMessages([
                                'not_regex' => 'Por seguridad del sistema SaaS, el nombre del taller no puede contener la palabra "Autonix".',
                            ])
                            // Toma toda la fila en móvil, 2 en PC
                            ->columnSpan(['default' => 1, 'md' => 2]),

                        Forms\Components\TextInput::make('telefono')
                            ->tel()
                            ->maxLength(255)
                            ->columnSpan(['default' => 1, 'md' => 1]),

                        Forms\Components\TextInput::make('whatsapp_publico')
                            ->tel()
                            ->maxLength(255)
                            ->columnSpan(['default' => 1, 'md' => 1]),

                        Forms\Components\Textarea::make('domicilio')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('horario_atencion')
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('logo_path')
                            ->label('Ruta del Logo')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ])->columns(['default' => 1, 'md' => 4]), // Responsivo: 1 en móvil, 4 en PC

                // SECCIÓN 2: CONTROL SAAS (Suscripciones)
                Forms\Components\Section::make('Control de Suscripción (SaaS)')
                    ->description('Administra los accesos y cortes de servicio de tu cliente.')
                    ->schema([
                        Forms\Components\Select::make('plan')
                            ->label('Plan Contratado')
                            ->options([
                                'Demo' => '🚀 En Periodo de Prueba (Demo)',
                                'Control' => '🔵 Control',
                                'Pro' => '🏁 Pro',
                                'Agencia' => '🚘 Agencia',
                            ])
                            ->default('Demo')
                            ->required(),

                        Forms\Components\DateTimePicker::make('fecha_suscripcion')
                            ->label('Fecha de Alta')
                            ->required(),

                        Forms\Components\DatePicker::make('vencimiento_suscripcion')
                            ->label('Próximo Corte / Fin de Suscripción'),

                        // PLUS / COMPLEMENTO
                        Forms\Components\Toggle::make('recordatorios_activo')
                            ->label('➕ Plus: Recordatorios por WhatsApp')
                            ->helperText('Avisa al cliente de su próximo servicio. Complemento de pago; configura Zernio más abajo.')
                            ->inline(false)
                            ->live(),

                        Forms\Components\TextInput::make('recordatorios_precio')
                            ->label('Precio mensual del Plus')
                            ->numeric()->prefix('$')->suffix('MXN')->default(300)
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('recordatorios_activo')),

                        Forms\Components\Toggle::make('sitio_activo')
                            ->label('🌐 Plus: Sitio web y citas en línea')
                            ->helperText('Complemento de pago, independiente del Plus WhatsApp. El taller lo configura y publica desde "Sitio Web" ({slug}.app.autonix.com.mx).')
                            ->inline(false)
                            ->live(),

                        Forms\Components\TextInput::make('sitio_precio')
                            ->label('Precio mensual del Plus Sitio Web')
                            ->numeric()->prefix('$')->suffix('MXN')->default(299)
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('sitio_activo')),

                        // EL BOTÓN DEL PÁNICO (Tu campo 'activo')
                        Forms\Components\Toggle::make('activo')
                            ->label('Taller Activo (Permitir acceso al sistema)')
                            ->onColor('success')
                            ->offColor('danger')
                            ->inline(false)
                            ->required(),
                    ])->columns(['default' => 1, 'md' => 2]), // Responsivo

                // SECCIÓN 3: CONFIGURACIÓN DE API (Twilio)
                Forms\Components\Section::make('Configuración de Mensajería (Twilio API)')
                    ->description('Credenciales exclusivas para el envío de WhatsApp de este taller.')
                    ->collapsed()
                    ->schema([
                        Forms\Components\TextInput::make('twilio_sid')
                            ->label('Account SID')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('twilio_token')
                            ->label('Auth Token')
                            ->password()
                            ->revealable()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('twilio_whatsapp')
                            ->label('Número de WhatsApp (Twilio)')
                            ->placeholder('Ej. +14155238886')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('twilio_tpl_estatus')
                            ->label('Template ID: Estatus')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('twilio_tpl_cotizacion')
                            ->label('Template ID: Cotización')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('twilio_tpl_recordatorio')
                            ->label('Template ID: Recordatorio')
                            ->maxLength(255),
                    ])->columns(['default' => 1, 'md' => 3]), // Responsivo

                // SECCIÓN: RECORDATORIOS DE PRÓXIMO SERVICIO (WhatsApp vía Zernio, servicio adicional)
                Forms\Components\Section::make('Recordatorios de Próximo Servicio (Zernio)')
                    ->description('Servicio adicional de pago. Envía WhatsApp automático al cliente antes de su próximo servicio.')
                    ->collapsed()
                    ->schema([
                        Forms\Components\TextInput::make('zernio_profile_id')
                            ->label('Zernio Profile ID')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('zernio_account_id')
                            ->label('Zernio Account ID (WhatsApp)')
                            ->helperText('Opcional: si se deja vacío se resuelve solo desde el Profile ID.')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('tope_mensajes_mensual')
                            ->label('Tope de mensajes al mes')
                            ->numeric()->minValue(0)->default(150),
                        Forms\Components\TextInput::make('mensajes_wa_mes')
                            ->label('Mensajes enviados este mes')
                            ->numeric()->disabled()->dehydrated(false),
                        Forms\Components\TextInput::make('intervalo_km_menor')
                            ->label('Servicio menor: cada (km)')->numeric()->minValue(1)->default(5000),
                        Forms\Components\TextInput::make('intervalo_meses_menor')
                            ->label('Servicio menor: cada (meses)')->numeric()->minValue(1)->default(3),
                        Forms\Components\TextInput::make('intervalo_km_mayor')
                            ->label('Servicio mayor: cada (km)')->numeric()->minValue(1)->default(10000),
                        Forms\Components\TextInput::make('intervalo_meses_mayor')
                            ->label('Servicio mayor: cada (meses)')->numeric()->minValue(1)->default(6),
                    ])->columns(['default' => 1, 'md' => 4]),

                // --- NUEVA SECCIÓN: INTELIGENCIA ARTIFICIAL ---
                Forms\Components\Section::make('Copiloto Inteligencia Artificial')
                    ->description('Asigna una API Key independiente para controlar los costos de OpenAI por taller.')
                    ->collapsed()
                    ->schema([
                        Forms\Components\TextInput::make('openai_api_key')
                            ->label('API Key de OpenAI')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\TextInput::make('limite_ia_mensual')
                    ->label('Límite de Consultas Mensuales')
                    ->numeric()
                    ->default(100)
                    ->required(),

                Forms\Components\TextInput::make('consumo_ia_mes')
                    ->label('Consumo Actual del Mes')
                    ->numeric()
                    ->default(0)
                    ->disabled()
                    ->helperText('Se reinicia a 0 cada mes.'),

                // --- NUEVA SECCIÓN: DATOS DEL EMISOR (SAT) ---
                \Filament\Forms\Components\Section::make('Datos Fiscales del Taller (Emisor)')
                    ->description('Estos datos son obligatorios para que el taller pueda emitir facturas (CFDI 4.0).')
                    ->icon('heroicon-o-identification')
                    ->schema([
                        \Filament\Forms\Components\TextInput::make('rfc')
                            ->label('RFC del Taller')
                            ->maxLength(13)
                            ->extraInputAttributes(['style' => 'text-transform: uppercase;']),

                        \Filament\Forms\Components\TextInput::make('razon_social')
                            ->label('Razón Social (Nombre legal)')
                            ->helperText('Exactamente como aparece en la Constancia de Situación Fiscal del Taller.'),

                        \Filament\Forms\Components\TextInput::make('codigo_postal')
                            ->label('Código Postal (Lugar de Expedición)')
                            ->maxLength(5)
                            ->numeric(),

                        \Filament\Forms\Components\Select::make('regimen_fiscal')
                            ->label('Régimen Fiscal del Taller')
                            ->searchable()
                            ->options([
                                '601' => '601 - General de Ley Personas Morales',
                                '612' => '612 - Personas Físicas con Actividades Empresariales y Profesionales',
                                '621' => '621 - Incorporación Fiscal (RIF)',
                                '626' => '626 - Régimen Simplificado de Confianza (RESICO)',
                            ]),
                    ])->columns(['default' => 1, 'md' => 2]), // Responsivo

                // --- NUEVA SECCIÓN: CONFIGURACIÓN DE FISCALAPI ---
                \Filament\Forms\Components\Section::make('Credenciales de Facturación (Fiscal API)')
                    ->icon('heroicon-o-key')
                    ->schema([
                        \Filament\Forms\Components\Toggle::make('facturacion_produccion')
                            ->label('Habilitar Modo Producción (Facturas Reales)')
                            ->inline(false)
                            ->columnSpanFull(),

                        \Filament\Forms\Components\TextInput::make('facturapi_key_test')
                            ->label('API Key (Pruebas)')
                            ->password()
                            ->revealable(),

                        \Filament\Forms\Components\TextInput::make('fiscalapi_tenant_test')
                            ->label('Tenant Key / TID (Pruebas)')
                            ->password()
                            ->revealable(),

                        \Filament\Forms\Components\TextInput::make('facturapi_key_live')
                            ->label('API Key (Producción)')
                            ->password()
                            ->revealable(),

                        \Filament\Forms\Components\TextInput::make('fiscalapi_tenant_live')
                            ->label('Tenant Key / TID (Producción)')
                            ->password()
                            ->revealable(),
                    ])->columns(['default' => 1, 'md' => 2]), // Responsivo
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nombre_comercial')
                    ->label('Taller')
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\BadgeColumn::make('plan')
                    ->label('Plan')
                    ->colors([
                        'success' => 'prueba',
                        'primary' => 'basico',
                        'warning' => 'pro',
                        'danger' => 'premium',
                    ])
                    ->searchable(),

                Tables\Columns\IconColumn::make('sitio_activo')
                    ->label('Plus Sitio Web')
                    ->boolean()
                    ->toggleable(),

                Tables\Columns\IconColumn::make('recordatorios_activo')
                    ->label('Plus WhatsApp')
                    ->boolean()
                    ->toggleable(),

                // --- NUEVA COLUMNA: CLIENTE DESDE ---
                Tables\Columns\TextColumn::make('fecha_suscripcion')
                    ->label('Cliente desde')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('vencimiento_suscripcion')
                    ->label('Vencimiento')
                    ->date('d M Y')
                    ->sortable()
                    // Magia: Le pone un texto rojo debajo si ya se venció
                    ->description(fn (Taller $record) => $record->vencimiento_suscripcion && \Carbon\Carbon::parse($record->vencimiento_suscripcion)->endOfDay()->isPast() ? '¡VENCIDO!' : ''),

                // EL INDICADOR DEL KILL SWITCH
                Tables\Columns\IconColumn::make('activo')
                    ->label('Acceso')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-lock-closed') // Si no está activo, muestra un candado
                    ->trueColor('success')
                    ->falseColor('danger'),

                Tables\Columns\TextColumn::make('telefono')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // --- NUEVO: ORDENAMIENTO POR DEFECTO ---
            // 'desc' mostrará los talleres más recientes primero.
            // Si prefieres ver a los más antiguos primero, cambia 'desc' por 'asc'.
            ->defaultSort('fecha_suscripcion', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('activo')
                    ->label('Estado de Acceso')
                    ->placeholder('Todos')
                    ->trueLabel('Solo Activos')
                    ->falseLabel('Suspendidos / Bloqueados'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),

                // --- BOTÓN: REGENERAR ACCESOS ---
                Tables\Actions\Action::make('regenerar_accesos')
                    ->label('Regenerar Accesos')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Regenerar Contraseña de Administrador')
                    ->modalDescription('Como las contraseñas están encriptadas por seguridad, no es posible ver la actual. ¿Deseas generar una contraseña nueva para el administrador principal de este taller?')
                    ->modalSubmitActionLabel('Sí, generar nueva contraseña')
                    ->action(function (\App\Models\Taller $record) {
                        // Buscamos al primer usuario creado para este taller (el admin principal)
                        $adminUser = \App\Models\User::where('taller_id', $record->id)->orderBy('id', 'asc')->first();

                        if (!$adminUser) {
                            \Filament\Notifications\Notification::make()
                                ->title('Error')
                                ->body('Este taller aún no tiene un usuario administrador asignado.')
                                ->danger()
                                ->send();
                            return;
                        }

                        // Generamos una nueva contraseña temporal
                        $nuevaPassword = \Illuminate\Support\Str::password(8, true, true, false, false);

                        // Actualizamos al usuario (Sin Hash::make)
                        $adminUser->update([
                            'password' => $nuevaPassword
                        ]);

                        // Mostramos la alerta persistente con los nuevos datos
                        \Filament\Notifications\Notification::make()
                            ->title('🔑 Nuevos Accesos Generados')
                            ->body(new \Illuminate\Support\HtmlString("
                                Copia estos datos y envíaselos a tu cliente:<br><br>
                                <strong>Usuario:</strong> {$adminUser->email}<br>
                                <strong>Nueva Contraseña:</strong> {$nuevaPassword}
                            "))
                            ->success()
                            ->persistent()
                            ->send();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }



    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTallers::route('/'),
            'create' => Pages\CreateTaller::route('/create'),
            'edit' => Pages\EditTaller::route('/{record}/edit'),
        ];
    }
}
