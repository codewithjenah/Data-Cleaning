<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfileController extends Controller
{
    public function updateAvatar(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'avatar' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=2048,max_height=2048',
            ],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $previousPath = $user->avatar_path;
        $avatarPath = $validated['avatar']->store('avatars/'.$user->getKey(), 'local');

        if ($avatarPath === false) {
            throw new RuntimeException('The profile avatar could not be saved.');
        }

        $user->avatar_path = $avatarPath;
        $user->save();

        if (is_string($previousPath) && Storage::disk('local')->exists($previousPath)) {
            if (! Storage::disk('local')->delete($previousPath)) {
                Log::warning('The previous profile avatar could not be removed.', [
                    'user_id' => $user->getKey(),
                ]);
            }
        }

        return back()
            ->with('status', 'Your profile avatar has been updated.');
    }

    public function avatar(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $avatarPath = $user->avatar_path;

        abort_unless(
            is_string($avatarPath) && Storage::disk('local')->exists($avatarPath),
            404,
        );

        return response()->file(
            Storage::disk('local')->path($avatarPath),
            ['Cache-Control' => 'private, no-store'],
        );
    }
}
