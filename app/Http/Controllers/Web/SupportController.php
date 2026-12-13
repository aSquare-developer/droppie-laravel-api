<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportMessageRequest;
use App\Http\Requests\StoreSupportThreadRequest;
use App\Models\SupportThread;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The user's side of support. Routes check the thread with SupportThreadPolicy ("can" middleware).
 */
class SupportController extends Controller
{
    public function __construct(private SupportService $support) {}

    public function index(Request $request): View
    {
        return view('support.index', [
            'threads' => $this->support->threadsForUser($request->user()),
            'maxOpen' => SupportThread::MAX_OPEN_PER_USER,
        ]);
    }

    public function store(StoreSupportThreadRequest $request): RedirectResponse
    {
        $thread = $this->support->createThread(
            $request->user(),
            $request->validated('subject'),
            $request->validated('body'),
        );

        return redirect()
            ->route('support.show', $thread)
            ->with('success', 'Your question was sent. Support will reply here, and you will get an email.');
    }

    public function show(SupportThread $thread): View
    {
        $thread->load(['messages' => fn ($messages) => $messages->orderBy('id')]);
        $this->support->markReadByUser($thread);

        return view('support.show', ['thread' => $thread]);
    }

    public function storeMessage(StoreSupportMessageRequest $request, SupportThread $thread): RedirectResponse
    {
        $this->support->addUserMessage($thread, $request->user(), $request->validated('body'));

        return redirect()->route('support.show', $thread)->with('success', 'Message sent.');
    }
}
