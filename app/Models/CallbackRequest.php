<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasProcessingWorkflow;
use App\Models\Concerns\HasResponseTracking;
use App\Models\Concerns\SearchesRequestContacts;
use App\Support\Seo;
use Illuminate\Database\Eloquent\Model;

class CallbackRequest extends Model
{
    use BelongsToCustomer, HasProcessingWorkflow, HasResponseTracking, SearchesRequestContacts;

    public const TYPES = [
        'callback' => 'Обратный звонок',
        'vehicle_selection' => 'Индивидуальный подбор',
        'installation' => 'Заявка на установку',
    ];

    public const SOURCES = [
        'widget' => 'Кнопка обратного звонка', 'home' => 'Подбор на главной',
        'picker' => 'Подбор по автомобилю', 'catalog' => 'Каталог багажников',
        'installation' => 'Страница установки',
    ];

    public const EQUIPMENT = [
        'rack' => 'Автобагажник', 'box' => 'Автобокс', 'bike' => 'Велокрепление',
        'ski' => 'Крепление для лыж', 'set' => 'Комплект оборудования', 'other' => 'Нужна консультация',
    ];

    public const STATUS_NEW = 'new';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $hidden = ['callback_token'];

    protected $fillable = [
        'callback_token', 'consent_accepted_at', 'consent_version', 'consent_text', 'assignee_id', 'name', 'phone', 'status',
        'request_type', 'source', 'vehicle_configuration_id', 'vehicle_make', 'vehicle_model',
        'vehicle_year', 'vehicle_details', 'equipment_type', 'comment',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->request_type ?? 'callback'];
    }

    public function vehicleLabel(): string
    {
        return app(Seo::class)->vehicleName((string) $this->vehicle_make, (string) $this->vehicle_model, (string) $this->vehicle_year);
    }

    public function vehicleDetailsLabel(): string
    {
        $seo = app(Seo::class);
        $parts = [];
        foreach (explode(' · ', (string) $this->vehicle_details) as $detail) {
            $detail = $seo->vehicleName('', $detail);
            if ($this->vehicle_model && str_starts_with($detail, $this->vehicle_model.' ')) {
                $detail = trim(mb_substr($detail, mb_strlen($this->vehicle_model)));
            }
            if ($detail !== '' && $detail !== (string) $this->vehicle_year) {
                $parts[] = $detail;
            }
        }

        return implode(' · ', array_unique($parts));
    }

    protected function casts(): array
    {
        return ['consent_accepted_at' => 'datetime', 'archived_at' => 'datetime', 'anonymized_at' => 'datetime'];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_NEW => 'Новая',
            self::STATUS_IN_PROGRESS => 'В работе',
            self::STATUS_COMPLETED => 'Завершена',
            self::STATUS_CANCELLED => 'Отменена',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    /** @return array<string, string> */
    protected function processingActions(): array
    {
        return [self::STATUS_COMPLETED => 'Завершить'];
    }

    protected function cancelActionLabel(): string
    {
        return 'Отменить заявку';
    }
}
