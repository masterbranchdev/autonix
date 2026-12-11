<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\Taller;
use App\Services\Sitio\SitioPerfil;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

class SitioWeb extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationGroup = 'Operación del Taller';

    protected static ?string $navigationLabel = 'Sitio Web';

    protected static ?string $title = 'Sitio Web Público';

    protected static ?string $slug = 'sitio-web';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.sitio-web';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Solo administradores del taller, y solo si Autonix habilitó el sitio para ese taller. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        if ($user === null || ! $user->taller?->sitio_activo) {
            return false;
        }

        return $user->roles->pluck('name')
            ->map(fn (string $rol): string => strtolower($rol))
            ->intersect(['admin taller', 'super_admin', 'admin'])
            ->isNotEmpty();
    }

    public function mount(): void
    {
        $taller = $this->taller();
        $this->form->fill($taller->only([
            'slug', 'sitio_publicado', 'sitio_descripcion', 'sitio_color', 'sitio_portada', 'sitio_galeria',
            'sitio_instagram', 'sitio_tiktok', 'sitio_facebook', 'sitio_maps_url',
            'agenda_modo', 'agenda_notificar_correo', 'agenda_horario', 'agenda_intervalo_min', 'agenda_capacidad', 'agenda_cupo_pendientes', 'agenda_cupo_total', 'agenda_dias_max', 'agenda_anticipacion_horas',
        ]));
    }

    public function form(Form $form): Form
    {
        $imagen = fn (string $campo, string $prefijo) => FileUpload::make($campo)
            ->disk('s3')
            ->directory('talleres/'.auth()->user()->taller_id.'/sitio')
            ->visibility('public')
            ->image()
            ->imageEditor()
            ->maxSize(2048)
            ->moveFiles()
            ->getUploadedFileNameForStorageUsing(
                fn (\Illuminate\Http\UploadedFile $file): string => $prefijo.'_'.auth()->user()->taller_id.'_'.uniqid().'.'.$file->getClientOriginalExtension()
            );

        return $form
            ->schema([
                Section::make('Publicación')
                    ->icon('heroicon-o-globe-alt')
                    ->schema([
                        Toggle::make('sitio_publicado')->label('Sitio publicado')->inline(false)
                            ->helperText('Si está apagado, la página pública no se muestra.'),
                        TextInput::make('slug')->label('Dirección del sitio')
                            ->prefix(config('sitio.esquema').'://')
                            ->suffix('.'.config('sitio.dominio'))
                            ->disabled()->dehydrated(false),
                    ])->columns(2),

                Section::make('Perfil')
                    ->schema([
                        Placeholder::make('logo_info')->label('Logotipo')
                            ->content(new HtmlString('Se usa el logotipo de <strong>Perfil del Taller</strong>.')),
                        TextInput::make('sitio_color')->label('Color del tema')->type('color')->default(SitioPerfil::DEFAULT_COLOR),
                        Textarea::make('sitio_descripcion')->label('Descripción')->rows(3)->maxLength(600)->columnSpanFull(),
                        $imagen('sitio_portada', 'portada')->label('Portada')->columnSpanFull(),
                        $imagen('sitio_galeria', 'galeria')->label('Galería')->multiple()->reorderable()->maxFiles(SitioPerfil::MAX_GALERIA)->columnSpanFull(),
                    ])->columns(2),

                Section::make('Redes y ubicación')
                    ->description('Solo enlaces https de Instagram, TikTok, Facebook y Google Maps.')
                    ->schema([
                        TextInput::make('sitio_instagram')->label('Instagram')->url()->rule(fn () => $this->reglaRed('instagram')),
                        TextInput::make('sitio_tiktok')->label('TikTok')->url()->rule(fn () => $this->reglaRed('tiktok')),
                        TextInput::make('sitio_facebook')->label('Facebook')->url()->rule(fn () => $this->reglaRed('facebook')),
                        TextInput::make('sitio_maps_url')->label('Enlace de Google Maps')->url()->rule(fn () => $this->reglaRed('google_maps')),
                    ])->columns(2),

                Section::make('Agenda en línea')
                    ->description('La cita es el ingreso del vehículo. Define cuándo recibes y cuántos vehículos por horario.')
                    ->schema([
                        TextInput::make('agenda_notificar_correo')->label('Correo para avisos de citas (opcional)')->email()->maxLength(120)
                            ->helperText('Además de la campanita del panel, te llega un correo por cada cita nueva, y si queda pendiente de confirmar te lo indica en el asunto.'),
                        Select::make('agenda_modo')->label('Botón de cita')
                            ->options(['calendario' => 'Solo calendario', 'whatsapp' => 'Solo WhatsApp', 'ambos' => 'Calendario y WhatsApp'])
                            ->required()->native(false),
                        TextInput::make('agenda_intervalo_min')->label('Intervalo entre horarios (min)')->numeric()->minValue(10)->maxValue(240)->required(),
                        TextInput::make('agenda_capacidad')->label('Vehículos que puedes recibir por horario')->numeric()->minValue(1)->maxValue(50)->required(),
                        TextInput::make('agenda_cupo_total')->label('Vehículos que puedes recibir por día (total)')->numeric()->minValue(1)->maxValue(500)
                            ->helperText('Tope diario de citas sumando servicios automáticos y por confirmar. Al llegar al límite, ese día ya no se ofrece. Vacío = sin límite.'),
                        TextInput::make('agenda_cupo_pendientes')->label('Cupo diario de servicios por confirmar (inspecciones, revisiones)')->numeric()->minValue(1)->maxValue(500)
                            ->helperText('Total por día entre TODOS los servicios con confirmación manual. Al llegar al límite, ya no se ofrecen ese día. Vacío = sin límite.'),
                        TextInput::make('agenda_dias_max')->label('Días hacia adelante que se puede agendar')->numeric()->minValue(1)->maxValue(180)->required(),
                        TextInput::make('agenda_anticipacion_horas')->label('Anticipación mínima (horas)')->numeric()->minValue(0)->maxValue(168)->required(),
                        Repeater::make('agenda_horario')->label('Horario de recepción')
                            ->schema([
                                Select::make('weekday')->label('Día')->native(false)->required()->options([
                                    1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 0 => 'Domingo',
                                ]),
                                TimePicker::make('start')->label('Desde')->seconds(false)->required(),
                                TimePicker::make('end')->label('Hasta')->seconds(false)->required()->after('start'),
                            ])->columns(3)->defaultItems(0)->addActionLabel('Agregar horario')->columnSpanFull(),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    /** @return \Closure(string, mixed, \Closure): void */
    private function reglaRed(string $red): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($red): void {
            if (filled($value) && ! SitioPerfil::isSocialUrl($red, $value)) {
                $fail('Debe ser un enlace https válido de '.match ($red) {
                    'google_maps' => 'Google Maps',
                    default => ucfirst($red),
                }.'.');
            }
        };
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [Action::make('save')->label('Guardar cambios')->submit('save')->color('primary')];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $taller = $this->taller();

        $galeriaAntes = array_values((array) $taller->sitio_galeria);
        $portadaAntes = $taller->sitio_portada;

        $taller->update([
            'sitio_publicado' => (bool) ($data['sitio_publicado'] ?? false),
            'sitio_descripcion' => $data['sitio_descripcion'] ?? null,
            'sitio_color' => $data['sitio_color'] ?? SitioPerfil::DEFAULT_COLOR,
            'sitio_portada' => $data['sitio_portada'] ?? null,
            'sitio_galeria' => array_values((array) ($data['sitio_galeria'] ?? [])),
            'sitio_instagram' => $data['sitio_instagram'] ?? null,
            'sitio_tiktok' => $data['sitio_tiktok'] ?? null,
            'sitio_facebook' => $data['sitio_facebook'] ?? null,
            'sitio_maps_url' => $data['sitio_maps_url'] ?? null,
            'agenda_modo' => $data['agenda_modo'],
            'agenda_notificar_correo' => $data['agenda_notificar_correo'] ?? null,
            'agenda_horario' => array_values((array) ($data['agenda_horario'] ?? [])),
            'agenda_intervalo_min' => (int) $data['agenda_intervalo_min'],
            'agenda_capacidad' => (int) $data['agenda_capacidad'],
            'agenda_cupo_total' => filled($data['agenda_cupo_total'] ?? null) ? (int) $data['agenda_cupo_total'] : null,
            'agenda_cupo_pendientes' => filled($data['agenda_cupo_pendientes'] ?? null) ? (int) $data['agenda_cupo_pendientes'] : null,
            'agenda_dias_max' => (int) $data['agenda_dias_max'],
            'agenda_anticipacion_horas' => (int) $data['agenda_anticipacion_horas'],
        ]);

        // Archivos que el taller reemplazó o quitó: se borran del bucket.
        SitioPerfil::eliminarHuerfanos(
            [$portadaAntes, ...$galeriaAntes],
            [$taller->sitio_portada, ...array_values((array) $taller->sitio_galeria)],
        );

        Notification::make()->success()->title('Sitio actualizado')->send();
    }

    private function taller(): Taller
    {
        return Taller::query()->findOrFail(auth()->user()->taller_id);
    }
}
