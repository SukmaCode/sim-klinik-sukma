<?php

namespace App\Modules\Visit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Visit\Http\Requests\QueueActionRequest;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Services\QueueService;
use Illuminate\Http\RedirectResponse;

class QueueActionController extends Controller
{
    public function __construct(
        private readonly QueueService $queueService,
    ) {}

    public function action(QueueActionRequest $request, QueueEntry $queueEntry): RedirectResponse
    {
        $validated = $request->validated();

        $this->queueService->performAction(
            actor: $request->user(),
            entry: $queueEntry,
            action: (string) $validated['action'],
            notes: $validated['notes'] ?? null,
            priorityLevel: isset($validated['priority_level']) ? (int) $validated['priority_level'] : null,
            request: $request,
        );

        return back()->with('success', 'Status antrean berhasil diperbarui dan dicatat ke log panggilan.');
    }
}
