<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Notification::where('user_id', $request->user()->id)->where('channel', 'in_app');

        $page = (clone $query)->latest('id')->paginate(30);
        $page->getCollection()->transform(fn (Notification $n) => $n->toApi());

        return response()->json(array_merge($page->toArray(), ['unread' => (clone $query)->whereNull('read_at')->count()]));
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $notification = Notification::where('user_id', $request->user()->id)->where('channel', 'in_app')->findOrFail($id);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return response()->json(['data' => $notification->toApi()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)->where('channel', 'in_app')->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'All read.']);
    }

    /** Internal: messages that carry a secret (codes, reset links). Sent now, contents not stored. */
    public function send(Request $request, Notifier $notifier): JsonResponse
    {
        $data = $request->validate([
            'template' => ['required', 'in:verify_email,password_reset'],
            'to.user_id' => ['nullable', 'integer'],
            'to.email' => ['required', 'email'],
            'to.name' => ['nullable', 'string'],
            'data' => ['required', 'array'],
        ]);

        $failed = $notifier->send($data['template'], $data['to'], $data['data'] + ['name' => $data['to']['name'] ?? ''], null, secret: true);

        return $failed
            ? response()->json(['message' => 'Could not send the email.'], 502)
            : response()->json(['message' => 'Sent.']);
    }
}
