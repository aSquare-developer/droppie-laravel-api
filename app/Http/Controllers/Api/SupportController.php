<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportMessageRequest;
use App\Http\Requests\StoreSupportThreadRequest;
use App\Http\Resources\SupportThreadResource;
use App\Models\SupportThread;
use App\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Support for the mobile client: the user's side only. Staff answer on the web.
 */
class SupportController extends Controller
{
    public function __construct(private SupportService $support) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SupportThreadResource::collection($this->support->threadsForUser($request->user()));
    }

    public function store(StoreSupportThreadRequest $request): JsonResponse
    {
        $thread = $this->support->createThread(
            $request->user(),
            $request->validated('subject'),
            $request->validated('body'),
        );

        return $this->threadWithMessages($thread)->response()->setStatusCode(201);
    }

    public function show(SupportThread $thread): SupportThreadResource
    {
        $resource = $this->threadWithMessages($thread);
        $this->support->markReadByUser($thread);

        return $resource;
    }

    public function storeMessage(StoreSupportMessageRequest $request, SupportThread $thread): JsonResponse
    {
        $this->support->addUserMessage($thread, $request->user(), $request->validated('body'));

        return $this->threadWithMessages($thread)->response()->setStatusCode(201);
    }

    private function threadWithMessages(SupportThread $thread): SupportThreadResource
    {
        $thread = $thread->fresh();
        $thread->load(['messages' => fn ($messages) => $messages->orderBy('id')]);
        // Before markReadByUser, so has_new_reply reflects what the user had not seen yet.
        $thread->setAttribute('has_new_reply', $thread->hasNewReplyForUser());

        return new SupportThreadResource($thread);
    }
}
