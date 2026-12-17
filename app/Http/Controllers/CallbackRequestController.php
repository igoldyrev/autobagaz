<?php

namespace App\Http\Controllers;

use App\Http\Requests\CallbackRequestStoreRequest;
use App\Models\CallbackRequest;
use App\Services\OrderNotifications;
use App\Services\OrderWorkflow;
use App\Support\PersonalDataConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CallbackRequestController extends Controller
{
    public function store(CallbackRequestStoreRequest $request, OrderNotifications $notifications): RedirectResponse
    {
        $callbackRequest = DB::transaction(function () use ($request, $notifications) {
            $callbackRequest = CallbackRequest::query()->firstOrCreate([
                'callback_token' => $request->validated('callback_token') ?? (string) Str::uuid(),
            ], [
                ...$request->consultationData(),
                ...PersonalDataConsent::attributes(),
                'assignee_id' => app(OrderWorkflow::class)->defaultAssigneeId(),
            ]);
            if ($callbackRequest->wasRecentlyCreated) {
                $notifications->recordCallback($callbackRequest);
            }

            return $callbackRequest;
        }, 3);

        if (! $callbackRequest->wasRecentlyCreated) {
            return back()->with('callback_success', 'Заявка уже принята. Мы перезвоним вам в ближайшее время.');
        }

        $notifications->dispatchPending(callbackId: $callbackRequest->id);

        return back()
            ->with('callback_success', 'Заявка принята. Мы перезвоним вам в ближайшее время.')
            ->with('metrika_goal', match ($callbackRequest->request_type) {
                'vehicle_selection' => 'vehicle_selection_sent',
                'installation' => 'installation_request_sent',
                default => 'callback_sent',
            });
    }
}
