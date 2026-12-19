<?php

namespace App\Http\Controllers\Staff;

use App\Events\ConversationTyping;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ConversationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Changing one's own messages, and the small things around a chat. */
class MessageController extends Controller
{
    public function update(Request $request, Message $message, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize('update', $message);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']], ['body.required' => 'Write a message first.']);
        $conversations->edit($message, $request->user(), $data['body']);

        return back();
    }

    public function destroy(Request $request, Message $message, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize('delete', $message);
        $conversations->delete($message, $request->user());

        return back();
    }

    public function mute(Request $request, Conversation $conversation, ConversationService $conversations): RedirectResponse
    {
        Gate::authorize('view', $conversation);
        $conversations->mute($conversation, $request->user(), $request->boolean('muted'));

        return back();
    }

    public function typing(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('send', $conversation);
        ConversationTyping::dispatch($conversation, $request->user());

        return response()->noContent();
    }
}
