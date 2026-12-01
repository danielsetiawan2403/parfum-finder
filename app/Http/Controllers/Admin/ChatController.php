<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\EmailService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    // Batas waktu dianggap "tidak sedang membuka aplikasi" (menit) untuk MR-14.
    public const INACTIVE_MINUTES = 5;
    // Jeda minimal antar email notifikasi chat ke user yang sama (menit) agar tidak spam.
    public const EMAIL_COOLDOWN_MINUTES = 15;

    // Jumlah percakapan yang pesan terakhirnya dari user (belum dibalas admin).
    public static function pendingCount(): int
    {
        $latestIds = ChatMessage::query()
            ->selectRaw('MAX(id)')
            ->groupBy('user_id');

        return ChatMessage::query()
            ->whereIn('id', $latestIds)
            ->where('sender', 'user')
            ->count();
    }

    // Daftar user yang pernah chat (tanpa isi pesan). Yang perlu dibalas tampil paling atas.
    public function index(Request $request)
    {
        $users = $this->conversations();

        if ($request->ajax()) {
            return view('admin.chats._list', compact('users'));
        }

        return view('admin.chats.index', compact('users'));
    }

    // Room chat khusus satu user: di sinilah isi pesan ditampilkan.
    public function show(User $user)
    {
        $messages = $user->chatMessages()->orderBy('id')->get();

        abort_if($messages->isEmpty(), 404);

        return view('admin.chats.show', compact('user', 'messages'));
    }

    // Dipanggil JavaScript dengan jeda dinamis: kirim pesan yang id-nya lebih besar dari ?after=.
    public function poll(Request $request, User $user): JsonResponse
    {
        $after = max(0, (int) $request->query('after', 0));

        $messages = $user->chatMessages()
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json([
            'messages' => $messages->map(fn (ChatMessage $m) => $this->format($m))->values(),
        ]);
    }

    /**
     * Balas user + MR-14: kirim email pemberitahuan jika user tidak sedang membuka aplikasi
     * (dan email user sudah terverifikasi).
     */
    public function reply(Request $request, User $user, EmailService $emailService)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], [
            'body.required' => 'Balasan tidak boleh kosong.',
            'body.max'      => 'Balasan maksimal 1000 karakter.',
        ]);

        $body = trim($data['body']);

        $message = $user->chatMessages()->create([
            'sender' => 'admin',
            'body'   => $body,
        ]);

        // MR-14: Kirim notifikasi email jika user sedang tidak aktif di aplikasi.
        $this->notifyOfflineUserByEmail($user, $body, $emailService);

        if ($request->expectsJson()) {
            return response()->json(['message' => $this->format($message)], 201);
        }

        return redirect()->route('admin.chats.show', $user)
            ->with('success', "Balasan terkirim ke {$user->name}.");
    }

    private function notifyOfflineUserByEmail(User $user, string $body, EmailService $emailService): void
    {
        $isOffline = $user->last_seen_at === null
            || $user->last_seen_at->lt(now()->subMinutes(self::INACTIVE_MINUTES));

        if (! $isOffline) {
            return;
        }

        $cooldownPassed = $user->last_chat_email_notified_at === null
            || $user->last_chat_email_notified_at->lt(now()->subMinutes(self::EMAIL_COOLDOWN_MINUTES));

        if (! $cooldownPassed) {
            return;
        }

        $log = $emailService->sendChatReplyNotification($user, $body);

        if ($log->status === EmailLog::STATUS_SENT) {
            $user->last_chat_email_notified_at = now();
            $user->save();
        }
    }

    private function conversations()
    {
        $last = ChatMessage::query()
            ->selectRaw('user_id, MAX(created_at) AS last_at')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $unread = ChatMessage::query()
            ->where('sender', 'user')
            ->whereRaw("id > COALESCE((SELECT MAX(m.id) FROM chat_messages m WHERE m.user_id = chat_messages.user_id AND m.sender = 'admin'), 0)")
            ->selectRaw('user_id, COUNT(*) AS total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        return User::query()
            ->whereIn('id', $last->keys())
            ->get()
            ->each(function (User $user) use ($last, $unread) {
                $user->unread_count    = (int) ($unread[$user->id] ?? 0);
                $user->last_message_at = Carbon::parse($last[$user->id]->last_at);
            })
            ->sort(function ($a, $b) {
                $pendingA = $a->unread_count > 0;
                $pendingB = $b->unread_count > 0;

                if ($pendingA !== $pendingB) {
                    return $pendingA ? -1 : 1;
                }

                return $b->last_message_at <=> $a->last_message_at;
            })
            ->values();
    }

    private function format(ChatMessage $message): array
    {
        return [
            'id'     => $message->id,
            'sender' => $message->sender,
            'body'   => $message->body,
            'time'   => $message->created_at->locale('id')->translatedFormat('j M, H:i'),
        ];
    }
}
