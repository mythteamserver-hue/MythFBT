<?php

namespace App\Services\Forum;

use App\Models\Admin;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class ForumInstaller
{
    public function authorize(string $token): void
    {
        $configured = config('forum-install.token');
        abort_unless(config('forum-install.standalone') && is_string($configured) && strlen($configured) >= 32, 404);

        if (! hash_equals($configured, $token)) {
            throw ValidationException::withMessages(['install_token' => '安裝代碼無效。']);
        }
    }

    public function complete(array $input): void
    {
        $data = Validator::make($input, [
            'install_token' => ['required', 'string', 'max:256'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:72', Password::min(12)],
        ])->validate();
        $this->authorize($data['install_token']);

        DB::transaction(function () use ($data): void {
            $state = DB::table('forum_installation_state')->where('id', 1)->lockForUpdate()->firstOrFail();
            abort_if($state->completed_at !== null || Admin::query()->exists(), 404);

            Admin::query()->create([
                'name' => $data['name'], 'email' => Str::lower($data['email']),
                'password' => $data['password'], 'role' => 'super_admin', 'status' => 'active',
            ]);

            app(ForumFoundationSeeder::class)->run();
            DB::table('forum_installation_state')->where('id', 1)->update(['completed_at' => now()]);
        });
    }

    public function pending(): bool
    {
        return config('forum-install.standalone')
            && DB::table('forum_installation_state')->where('id', 1)->whereNull('completed_at')->exists()
            && ! Admin::query()->exists();
    }
}
