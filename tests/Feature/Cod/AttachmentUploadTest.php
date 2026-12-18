<?php

namespace Tests\Feature\Cod;

use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentUploadTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    public function test_up_to_four_photos_are_stored_privately_under_random_names(): void
    {
        $user = User::factory()->create();
        $photos = [
            UploadedFile::fake()->image('fuite.jpg', 80, 60),
            UploadedFile::fake()->image('zone.png', 80, 60),
            UploadedFile::fake()->image('a.webp', 20, 20),
            UploadedFile::fake()->image('b.jpg', 20, 20),
        ];

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload(['photos' => $photos]))
            ->assertSessionHasNoErrors();

        $attachments = Cod::query()->sole()->attachments;
        $this->assertCount(4, $attachments);

        $extensionByMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/heic' => 'heic',
        ];

        foreach ($attachments as $attachment) {
            $this->assertSame('private', $attachment->disk);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.(jpg|png|webp|heic)$/', $attachment->stored_name);
            // The stored name is generated, never derived from the uploaded name.
            $this->assertNotSame($attachment->original_name, $attachment->stored_name);
            // Photos are processed before storage, so the stored extension
            // follows the processed MIME type, not necessarily the upload's.
            $this->assertSame(
                $extensionByMime[$attachment->mime_type] ?? null,
                pathinfo($attachment->stored_name, PATHINFO_EXTENSION)
            );
            Storage::disk('private')->assertExists($attachment->path);
        }

        $this->assertSame('fuite.jpg', $attachments->first()->original_name);
        $this->assertSame($user->getKey(), $attachments->first()->uploaded_by_user_id);
    }

    public function test_a_fifth_photo_is_refused(): void
    {
        $photos = array_map(fn (int $i) => UploadedFile::fake()->image("p{$i}.jpg", 10, 10), range(1, 5));

        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload(['photos' => $photos]))
            ->assertSessionHasErrors('photos');

        $this->assertSame(0, Cod::query()->count());
    }

    public function test_a_photo_over_twenty_megabytes_is_refused(): void
    {
        $photo = UploadedFile::fake()->image('big.jpg', 10, 10)->size(20481);

        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload(['photos' => [$photo]]))
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, CodAttachment::query()->count());
    }

    public function test_a_file_that_is_not_really_an_image_is_refused(): void
    {
        $script = UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo "not an image";');
        $pdf = UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload(['photos' => [$script]]))
            ->assertSessionHasErrors('photos.0');

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload(['photos' => [$pdf]]))
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, Cod::query()->count());
    }

    public function test_photos_are_only_served_to_users_allowed_to_view_the_cod(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('cods.store'), $this->validPayload([
            'photos' => [UploadedFile::fake()->image('fuite.jpg', 30, 30)],
        ]));

        $cod = Cod::query()->sole();
        $attachment = $cod->attachments->first();
        $url = route('cods.attachments.show', [$cod, $attachment]);

        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs(User::factory()->inspector()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        // The photo of one COD is not reachable through another COD.
        $other = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $this->actingAs($owner)->get(route('cods.attachments.show', [$other, $attachment]))->assertNotFound();

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_sec33_photo_download_has_no_existence_oracle_for_unauthorized_users(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($owner)->post(route('cods.store'), $this->validPayload([
            'photos' => [UploadedFile::fake()->image('fuite.jpg', 30, 30)],
        ]));

        $cod = Cod::query()->sole();
        $attachment = $cod->attachments->first();
        $other = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        // Unauthorized plain user: existing and missing ids are both 403.
        $this->actingAs($stranger)
            ->get(route('cods.attachments.show', [$cod, $attachment]))->assertForbidden();
        $this->actingAs($stranger)
            ->get(route('cods.attachments.show', [$cod, 999999]))->assertForbidden();
        $this->actingAs($stranger)
            ->get(route('cods.attachments.show', [$other, $attachment]))->assertForbidden();

        // Authorized: own photo 200, missing and cross-COD ids 404.
        $this->actingAs($owner)
            ->get(route('cods.attachments.show', [$cod, $attachment]))->assertOk();
        $this->actingAs($owner)
            ->get(route('cods.attachments.show', [$cod, 999999]))->assertNotFound();
        $this->actingAs($owner)
            ->get(route('cods.attachments.show', [$other, $attachment]))->assertNotFound();
        $this->actingAs($inspector)
            ->get(route('cods.attachments.show', [$cod, 999999]))->assertNotFound();
        $this->actingAs($inspector)
            ->get(route('cods.attachments.show', [$other, $attachment]))->assertNotFound();
        $this->actingAs($inspector)
            ->get(route('cods.attachments.show', [$cod, $attachment]))->assertOk();
    }
}
