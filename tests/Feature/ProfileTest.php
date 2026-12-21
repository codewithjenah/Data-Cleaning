<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_upload_and_replace_a_private_profile_avatar(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('workbooks.index'))
            ->patch(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('first-avatar.png'),
            ])->assertRedirect(route('workbooks.index'))
            ->assertSessionHas('status', 'Your profile avatar has been updated.');

        $firstAvatarPath = $user->fresh()->avatar_path;
        $this->assertIsString($firstAvatarPath);
        Storage::disk('local')->assertExists($firstAvatarPath);

        $this->from(route('workbooks.index'))
            ->patch(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('updated-avatar.png'),
            ])->assertRedirect(route('workbooks.index'));

        $updatedAvatarPath = $user->fresh()->avatar_path;
        $this->assertNotSame($firstAvatarPath, $updatedAvatarPath);
        Storage::disk('local')->assertMissing($firstAvatarPath);
        Storage::disk('local')->assertExists($updatedAvatarPath);

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->get(route('profile.avatar'))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('profile.avatar'))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
    }

    public function test_user_can_upload_avatar_from_workspace_without_leaving_it(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('workbooks.index'))
            ->patch(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('workspace-avatar.png'),
            ])->assertRedirect(route('workbooks.index'))
            ->assertSessionHas('status', 'Your profile avatar has been updated.');

        $avatarPath = $user->fresh()->avatar_path;
        $this->assertIsString($avatarPath);
        Storage::disk('local')->assertExists($avatarPath);

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('data-avatar-upload-form', false)
            ->assertSee('data-avatar-upload', false);
    }

    public function test_profile_image_upload_rejects_images_that_are_too_large(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('workbooks.index'))
            ->patch(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('oversized.png', 2049, 10),
            ])->assertRedirect(route('workbooks.index'))
            ->assertSessionHasErrors(['avatar']);

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('local')->assertEmpty();
    }

    public function test_profile_image_upload_rejects_non_image_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('workbooks.index'))
            ->patch(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->create('avatar.txt', 10, 'text/plain'),
            ])->assertRedirect(route('workbooks.index'))
            ->assertSessionHasErrors(['avatar']);

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('local')->assertEmpty();
    }

    public function test_avatar_routes_require_authentication(): void
    {
        $this->get(route('profile.avatar'))->assertRedirect(route('login'));
        $this->patch(route('profile.avatar.update'))->assertRedirect(route('login'));
    }

    public function test_profile_route_is_removed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/profile')
            ->assertNotFound();
    }
}
