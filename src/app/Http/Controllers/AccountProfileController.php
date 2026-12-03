<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Community\MemberCards;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AccountProfileController extends Controller
{
    public function member(Request $request): View
    {
        $account = $request->user('web')->load('profile');

        return view('member.profile', compact('account'))->with('memberCard', app(MemberCards::class)->cards([$account->id])[$account->id] ?? null);
    }

    public function administrator(Request $request, ForumAccess $access): View
    {
        $actor = $access->requireModerator();
        $account = $request->user('admin');

        return view('admin.profile', compact('account', 'actor'));
    }

    public function updateMember(Request $request): RedirectResponse
    {
        return $this->save($request, 'web');
    }

    public function updateAdministrator(Request $request, ForumAccess $access): RedirectResponse
    {
        $access->requireModerator();

        return $this->save($request, 'admin');
    }

    private function save(Request $request, string $guard): RedirectResponse
    {
        $account = $request->user($guard);
        $sensitive = $request->input('email') !== $account->email || $request->filled('password');
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique($account->getTable(), 'email')->ignore($account->id)],
            'password' => ['nullable', 'string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail): void {
                if (strlen($value) > 72) {
                    $fail('密碼不能超過 72 bytes。');
                }
            }],
            'current_password' => [$sensitive ? 'required' : 'nullable', $sensitive ? 'current_password:'.$guard : 'string'],
        ];
        if ($guard === 'web') {
            $rules += ['display_name' => ['nullable', 'string', 'max:80'], 'bio' => ['nullable', 'string', 'max:1000'],
                'is_public' => ['required', 'boolean'], 'avatar' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
                'remove_avatar' => ['sometimes', 'boolean']];
        }
        $data = $request->validate($rules);
        $path = null;
        $previousAvatar = $guard === 'web' ? $account->profile?->avatar_path : null;
        try {
            if ($guard === 'web' && $request->hasFile('avatar')) {
                $file = $request->file('avatar');
                $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
                $path = $file->storeAs('profile-avatars/'.$account->uuid, Str::uuid().'.'.$extension, 'local');
                abort_unless(is_string($path), 503, '頭像儲存失敗。');
            }
            DB::transaction(function () use ($request, $account, $data, $guard, $path): void {
                $locked = $account->newQuery()->lockForUpdate()->findOrFail($account->id);
                abort_unless($locked->status === 'active', 403);
                abort_unless($locked->password === $account->password && $locked->email === $account->email, 409, '帳號資料已變更，請重新整理。');
                $locked->name = $data['name'];
                if ($locked->email !== $data['email']) {
                    $locked->email = $data['email'];
                    if ($guard === 'web') {
                        $locked->email_verified_at = null;
                    }
                }
                if (! empty($data['password'])) {
                    $locked->password = $data['password'];
                    $locked->remember_token = Str::random(60);
                }
                $locked->save();
                if ($guard === 'web') {
                    $profile = $locked->profile()->firstOrNew();
                    $profile->forceFill(['display_name' => $data['display_name'] ?? null, 'bio' => $data['bio'] ?? null,
                        'is_public' => (bool) $data['is_public']]);
                    if ($path || $request->boolean('remove_avatar')) {
                        $profile->avatar_path = $path;
                    }
                    $locked->profile()->save($profile);
                } else {
                    DB::table('forum_moderation_logs')->insert(['admin_id' => $locked->id, 'action' => 'account.profile',
                        'target_type' => 'admin', 'target_id' => $locked->id, 'ip' => $request->ip(), 'created_at' => now(),
                        'metadata' => json_encode(['password_changed' => ! empty($data['password'])])]);
                }
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        if ($previousAvatar && ($path || $request->boolean('remove_avatar')) && str_starts_with($previousAvatar, 'profile-avatars/'.$account->uuid.'/')) {
            Storage::disk('local')->delete($previousAvatar);
        }
        if (! empty($data['password'])) {
            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route($guard === 'web' ? 'member.login' : 'admin.login')->with('success', '密碼已更新，請重新登入。');
        }

        return redirect()->route($guard === 'web' ? 'member.profile' : 'admin.profile')->with('success', '個人資料已儲存。');
    }

    public function show(ForumAccess $access, string $uuid): View
    {
        $user = User::query()->where('uuid', $uuid)->where('status', 'active')->whereHas('profile', fn ($q) => $q->where('is_public', true))->with('profile')->firstOrFail();
        $profile = ['uuid' => $user->uuid, 'display_name' => $user->profile->display_name ?: $user->name,
            'bio' => $user->profile->bio, 'has_avatar' => $user->profile->avatar_path !== null];
        $threads = config('forum.public_routes') ? ForumThread::query()->publiclyVisible()->readableBy($access)->where('user_id', $user->id)
            ->with('board')->latest('published_at')->paginate(15) : null;

        return view('member.public-profile', compact('profile', 'threads'))->with('pluginProfileUserId', $user->id)
            ->with('memberCard', app(MemberCards::class)->cards([$user->id])[$user->id] ?? null);
    }

    public function avatar(Request $request, string $uuid): BinaryFileResponse
    {
        $user = User::query()->where('uuid', $uuid)->where('status', 'active')->with('profile')->firstOrFail();
        abort_unless($user->profile && ($user->profile->is_public || $request->user('web')?->is($user)), 404);
        $path = $user->profile->avatar_path;
        abort_unless(is_string($path) && preg_match('~^profile-avatars/'.preg_quote($user->uuid, '~').'/[a-f0-9-]+\.(png|jpg)$~D', $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store']);
    }
}
