<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArticuloResource\Pages;
use App\Filament\Resources\ArticuloResource\RelationManagers;
use App\Models\Articulo;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ArticuloResource extends Resource
{
    protected static ?string $model = Articulo::class;

    protected static ?string $navigationGroup = 'Catálogos e Inventario';
    protected static ?string $navigationLabel = 'Catálogo (Refacciones / M.O.)';
    protected static ?string $modelLabel = 'Artículo';
    protected static ?string $pluralModelLabel = 'Artículos';
    protected static ?string $navigationIcon = 'heroicon-o-swatch';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        // Sin excepciones. Todos los usuarios (incluyéndote) solo ven los datos de su propio taller.
        return parent::getEloquentQuery()->where('taller_id', auth()->user()->taller_id);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                \Filament\Forms\Components\Hidden::make('taller_id')->default(auth()->user()->taller_id),

                // NOTA: Le agregamos ->live() para que reaccione al instante con las sugerencias fiscales
                \Filament\Forms\Components\Select::make('tipo')
                    ->options(['Producto' => 'Producto (Refacción)', 'Servicio' => 'Servicio (Mano de obra)'])
                    ->required()
                    ->live(),

                \Filament\Forms\Components\TextInput::make('nombre')->required(),
                \Filament\Forms\Components\TextInput::make('precio')->numeric()->prefix('$')->required(),
                \Filament\Forms\Components\Toggle::make('maneja_stock')->label('¿Llevar control de inventario?')->live(),
                \Filament\Forms\Components\TextInput::make('stock')->numeric()->default(0)
                    ->hidden(fn (\Filament\Forms\Get $get) => !$get('maneja_stock')),

                // --- SITIO WEB PÚBLICO (solo para talleres con el sitio habilitado) ---
                \Filament\Forms\Components\Section::make('Sitio web y citas en línea')
                    ->icon('heroicon-o-globe-alt')
                    ->visible(fn (\Filament\Forms\Get $get) => (bool) auth()->user()->taller?->sitio_activo && $get('tipo') === 'Servicio')
                    ->schema([
                        \Filament\Forms\Components\Toggle::make('visible_en_sitio')->label('Mostrar en el sitio web')->live(),
                        \Filament\Forms\Components\Toggle::make('agendable')->label('Se puede agendar en línea')
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('visible_en_sitio')),
                        \Filament\Forms\Components\TextInput::make('orden_sitio')->label('Posición en el sitio')->numeric()->minValue(0)->maxValue(9999)->default(0)
                            ->helperText('Define el orden del catálogo: el número menor aparece primero (1, 2, 3…). Con el mismo número se ordenan por nombre.')
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('visible_en_sitio')),
                        \Filament\Forms\Components\Toggle::make('precio_desde')->label('Mostrar precio como "Desde"')
                            ->helperText('Úsalo si el costo varía: en el sitio aparecerá "Desde $X" con el Precio Base.')
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('visible_en_sitio')),
                        \Filament\Forms\Components\Toggle::make('confirmacion_automatica')->label('Confirmar citas automáticamente')
                            ->helperText('Apagado: la cita queda pendiente y cuenta dentro del cupo diario compartido de servicios por confirmar (se define en Sitio web → Agenda en línea).')
                            ->live()
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('visible_en_sitio')),
                        \Filament\Forms\Components\TextInput::make('cupo_diario')->label('Cupo diario de este servicio (opcional)')->numeric()->minValue(1)->maxValue(500)
                            ->helperText('Máximo de citas por día de este servicio (p. ej. servicio menor o mayor). Al llenarse, ya no se ofrece ese día. Vacío = sin límite propio.')
                            ->visible(fn (\Filament\Forms\Get $get) => (bool) $get('visible_en_sitio') && (bool) $get('confirmacion_automatica')),
                        \Filament\Forms\Components\TextInput::make('duracion_minutos')->label('Duración estimada (min)')->numeric()->minValue(5)->maxValue(1440)
                            ->helperText('Déjalo vacío si no se puede saber: se mostrará "por definir tras diagnóstico" y solo ocupará un horario de recepción.'),
                        \Filament\Forms\Components\Textarea::make('descripcion')->label('Descripción pública')->rows(4)->maxLength(500)->columnSpanFull(),
                        \Filament\Forms\Components\FileUpload::make('imagen')->label('Imagen')
                            ->disk('s3')->directory('talleres/'.auth()->user()->taller_id.'/sitio')->visibility('public')
                            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(3072)
                            ->imageResizeMode('cover')->imageResizeTargetWidth('800')->imageResizeTargetHeight('600')
                            ->columnSpanFull(),
                    ])->columns(2),

                // --- AQUÍ VA LA SECCIÓN FISCAL (Dentro del Formulario) ---
                \Filament\Forms\Components\Section::make('Configuración Fiscal (Opcional)')
                    ->icon('heroicon-o-calculator')
                    ->schema([
                        \Filament\Forms\Components\TextInput::make('clave_sat')
                            ->label('Clave Prod/Serv SAT')
                            ->placeholder('Ej. 81141601')
                            ->helperText(fn (\Filament\Forms\Get $get) =>
                            $get('tipo') === 'Servicio'
                                ? 'Sugerencia para Servicios: 81141601 (Mantenimiento de vehículos)'
                                : 'Sugerencia para Refacciones: 25174000 (Refacciones automotrices)' // <-- Clave corregida y segura
                            ),

                        \Filament\Forms\Components\TextInput::make('unidad_sat')
                            ->label('Clave de Unidad SAT')
                            ->placeholder('Ej. E48')
                            ->helperText(fn (\Filament\Forms\Get $get) =>
                            $get('tipo') === 'Servicio'
                                ? 'Sugerencia: E48 (Unidad de servicio)'
                                : 'Sugerencia: H87 (Pieza)'
                            ),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('nombre')
                    ->label('Nombre / Descripción')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                \Filament\Tables\Columns\TextColumn::make('tipo')
                    ->label('Tipo')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Producto' => 'info',
                        'Servicio' => 'success',
                        default => 'gray',
                    })
                    ->toggleable()
                    ->visibleFrom('md'), // Colapsa en móviles

                \Filament\Tables\Columns\TextColumn::make('precio')
                    ->label('Precio Base')
                    ->money('MXN')
                    ->sortable(),

                \Filament\Tables\Columns\IconColumn::make('maneja_stock')
                    ->label('¿Controla Stock?')
                    ->boolean()
                    ->toggleable()
                    ->visibleFrom('md'), // Colapsa en móviles

                \Filament\Tables\Columns\TextColumn::make('stock')
                    ->label('Existencias')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                // Aquí podrías agregar filtros más adelante
            ])
            ->actions([
                \Filament\Tables\Actions\ActionGroup::make([
                    \Filament\Tables\Actions\EditAction::make(),
                ])
                    ->label('Opciones')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->color('primary')
                    ->button(),
            ])
            ->bulkActions([
                \Filament\Tables\Actions\BulkActionGroup::make([
                    \Filament\Tables\Actions\DeleteBulkAction::make(),
                ]),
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
            'index' => Pages\ListArticulos::route('/'),
            'create' => Pages\CreateArticulo::route('/create'),
            'edit' => Pages\EditArticulo::route('/{record}/edit'),
        ];
    }
}
