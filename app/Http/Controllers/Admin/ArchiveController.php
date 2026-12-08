<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallbackRequest;
use App\Models\Order;
use App\Models\RentalRequest;
use App\Services\OrderArchive;
use App\Services\RequestArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ArchiveController extends Controller
{
    public function __construct(
        private readonly OrderArchive $orders,
        private readonly RequestArchive $requests,
    ) {}

    public function store(Request $request, int $record): RedirectResponse
    {
        [$model, $archive, $section] = $this->section($request);
        $entry = $model::query()->findOrFail($record);
        $archive->archive($entry, $request->user());

        return to_route($section.'.show', $entry)
            ->with('success', $entry instanceof Order ? 'Заказ перенесён в архив.' : 'Заявка перенесена в архив.');
    }

    public function destroy(Request $request, int $record): RedirectResponse
    {
        [$model, $archive, $section] = $this->section($request);
        $entry = $model::query()->findOrFail($record);
        $archive->restore($entry, $request->user());

        return to_route($section.'.show', $entry)
            ->with('success', $entry instanceof Order ? 'Заказ возвращён в список.' : 'Заявка возвращена в список.');
    }

    public function preview(Request $request): View
    {
        [$model, $archive, $section] = $this->section($request);
        $ids = $this->selectedIds($request);
        $entries = $model::query()->whereKey($ids)->get()->keyBy('id');
        if ($entries->count() !== count($ids)) {
            throw ValidationException::withMessages(['archive' => 'Некоторые выбранные записи не найдены. Обновите список.']);
        }

        return view('admin.partials.archive-confirmation', [
            'section' => $section,
            'heading' => $model === Order::class ? 'Архивировать выбранные заказы?' : 'Архивировать выбранные заявки?',
            'entries' => collect($ids)->map(function ($id) use ($entries, $archive): array {
                $entry = $entries->get($id);

                return ['id' => $entry->id, 'label' => $this->label($entry), 'blockers' => $archive->localBlockers($entry)];
            }),
        ]);
    }

    public function selected(Request $request): RedirectResponse
    {
        [$model, $archive, $section] = $this->section($request);
        $ids = $this->selectedIds($request);
        $entries = $model::query()->whereKey($ids)->get()->keyBy('id');
        $errors = [];
        $archived = 0;
        foreach ($ids as $id) {
            $entry = $entries->get($id);
            if ($entry === null) {
                $errors[] = 'Запись №'.$id.' не найдена.';

                continue;
            }
            try {
                $archive->archive($entry, $request->user());
                $archived++;
            } catch (ValidationException $exception) {
                $errors[] = $this->label($entry).' — '.implode(' ', $exception->errors()['archive']);
            }
        }

        $response = to_route($section.'.index');
        if ($archived > 0) {
            $response->with('success', 'Перенесено в архив: '.$archived.'.');
        }
        if ($errors !== []) {
            $response->with('archive_errors', $errors);
        }

        return $response;
    }

    private function section(Request $request): array
    {
        $section = $request->route('section');

        return match ($section) {
            'orders' => [Order::class, $this->orders, 'admin.orders'],
            'rental-requests' => [RentalRequest::class, $this->requests, 'admin.rental-requests'],
            'callback-requests' => [CallbackRequest::class, $this->requests, 'admin.callback-requests'],
        };
    }

    private function selectedIds(Request $request): array
    {
        return $request->validate([
            'records' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'records.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])['records'];
    }

    private function label(Order|CallbackRequest|RentalRequest $entry): string
    {
        return $entry instanceof Order ? $entry->number : '№'.$entry->id;
    }
}
