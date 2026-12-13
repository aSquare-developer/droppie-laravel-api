<?php

namespace App\Http\Controllers\Web;

use App\Enums\SupportThreadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportMessageRequest;
use App\Models\SupportThread;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The staff side of support (moderators and admins, "staff" middleware). Staff see the author's
 * name and email and which staff member wrote each reply; none of that reaches the user.
 */
class AdminSupportController extends Controller
{
    public function __construct(private SupportService $support) {}

    public function index(Request $request): View
    {
        $status = SupportThreadStatus::tryFrom((string) $request->query('status'));

        return view('admin.messages.index', [
            'threads' => $this->support->threadsForStaff($status),
            'status' => $status,
        ]);
    }

    public function show(SupportThread $thread): View
    {
        $thread->load([
            'user:id,email',
            'user.profile:id,user_id,first_name,last_name',
            'messages' => fn ($messages) => $messages->orderBy('id'),
            'messages.sender:id,email',
            'messages.sender.profile:id,user_id,first_name,last_name',
        ]);
        $this->support->markReadByStaff($thread);

        return view('admin.messages.show', ['thread' => $thread]);
    }

    public function reply(StoreSupportMessageRequest $request, SupportThread $thread): RedirectResponse
    {
        $this->support->addStaffReply($thread, $request->user(), $request->validated('body'));

        return redirect()->route('admin.messages.show', $thread)->with('success', 'Reply sent.');
    }

    public function close(SupportThread $thread): RedirectResponse
    {
        $this->support->close($thread);

        return redirect()->route('admin.messages.show', $thread)->with('success', 'Conversation closed.');
    }

    public function reopen(SupportThread $thread): RedirectResponse
    {
        $this->support->reopen($thread);

        return redirect()->route('admin.messages.show', $thread)->with('success', 'Conversation reopened.');
    }
}
