<?php

namespace App\Http\Requests;

use App\Models\CallbackRequest;
use App\Models\VehicleConfiguration;
use App\Support\CustomerPhone;
use App\Support\PersonalDataConsent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CallbackRequestStoreRequest extends FormRequest
{
    protected $errorBag = 'callback';

    private ?VehicleConfiguration $configuration = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $selection = $this->input('request_type') === 'vehicle_selection';
        $manual = $selection && ! $this->filled('vehicle_configuration_id');

        return [
            'request_type' => ['sometimes', 'required', 'string', Rule::in(array_keys(CallbackRequest::TYPES))],
            'source' => ['nullable', 'string', Rule::in(array_keys(CallbackRequest::SOURCES))],
            'vehicle_configuration_id' => [Rule::excludeIf(! $selection), 'nullable', 'integer', 'min:1'],
            'vehicle_make' => [Rule::excludeIf(! $manual), 'required', 'string', 'max:80'],
            'vehicle_model' => [Rule::excludeIf(! $manual), 'required', 'string', 'max:80'],
            'vehicle_year' => [Rule::excludeIf(! $selection), 'nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'equipment_type' => [Rule::excludeIf(! $selection), 'required', 'string', Rule::in(array_keys(CallbackRequest::EQUIPMENT))],
            'comment' => [Rule::excludeIf(! $selection), 'nullable', 'string', 'max:1000'],
            'callback_token' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['bail', 'required', 'string', 'max:32', new CustomerPhone],
            'personal_data_consent' => ['required', 'accepted'],
            'consent_version' => ['required', Rule::in([PersonalDataConsent::VERSION])],
            'website' => ['nullable', 'string', 'max:0'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('request_type') !== 'vehicle_selection' || ! $this->filled('vehicle_configuration_id')) {
                return;
            }

            $this->configuration = VehicleConfiguration::query()->active()
                ->whereHas('generation', fn ($query) => $query->active()
                    ->whereHas('vehicleModel', fn ($query) => $query->active()
                        ->whereHas('make', fn ($query) => $query->active())))
                ->with(['generation.vehicleModel.make', 'bodyStyle', 'roofType'])
                ->find($this->integer('vehicle_configuration_id'));
            if (! $this->configuration) {
                $validator->errors()->add('vehicle_configuration_id', 'Вариант автомобиля недоступен. Укажите автомобиль вручную.');

                return;
            }

            $from = $this->configuration->year_from ?: $this->configuration->generation->year_from;
            $to = $this->configuration->year_to ?: $this->configuration->generation->year_to;
            $year = $this->integer('vehicle_year');
            if ($year && (($from && $year < $from) || ($to && $year > $to))) {
                $validator->errors()->add('vehicle_year', 'Год выпуска не соответствует выбранной конфигурации.');
            }
        }];
    }

    public function consultationData(): array
    {
        $data = $this->safe()->only(['name', 'phone', 'request_type', 'source', 'vehicle_make', 'vehicle_model',
            'vehicle_configuration_id', 'vehicle_year', 'equipment_type', 'comment']);
        $configuration = $this->configuration;
        if ($configuration) {
            $model = $configuration->generation->vehicleModel;
            $data['vehicle_make'] = $model->make->name;
            $data['vehicle_model'] = $model->name;
            $data['vehicle_details'] = implode(' · ', array_filter([
                $configuration->generation->display_name, $configuration->display_name, $configuration->bodyStyle?->name, $configuration->roofType?->name,
            ]));
        }

        return $data;
    }

    public function messages(): array
    {
        return [
            'vehicle_make.required' => 'Укажите марку автомобиля.',
            'vehicle_model.required' => 'Укажите модель автомобиля.',
            'vehicle_year.between' => 'Проверьте год выпуска.',
            'equipment_type.required' => 'Выберите оборудование.',
            'personal_data_consent.required' => 'Подтвердите согласие на обработку персональных данных.',
            'personal_data_consent.accepted' => 'Подтвердите согласие на обработку персональных данных.',
            'consent_version.required' => 'Обновите страницу и подтвердите актуальную версию согласия.',
            'consent_version.in' => 'Текст согласия обновился. Обновите страницу и подтвердите новую версию.',
        ];
    }
}
