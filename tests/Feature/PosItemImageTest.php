<?php

namespace Tests\Feature;

use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PosItemImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_photo_is_stored_shown_on_the_till_and_removed(): void
    {
        Storage::fake('uploads');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $category = PosCategory::create(['name' => 'Mains']);

        $this->post(route('admin.pos.items.store'), [
            'pos_category_id' => $category->id,
            'name' => 'Rice and curry',
            'price' => 1500,
            'is_active' => true,
            'cover_image' => UploadedFile::fake()->image('rice.jpg', 1200, 900),
        ])->assertRedirect(route('admin.pos.items.index'));

        $item = PosItem::firstOrFail();
        $this->assertStringStartsWith('pos-items/', $item->cover_image);
        Storage::disk('uploads')->assertExists($item->cover_image);

        $this->get(route('admin.pos.sale'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('categories', fn ($categories) => collect($categories)->firstWhere('id', $category->id)['items'][0]['cover_image_url']
                === '/uploads/'.$item->cover_image));

        $old = $item->cover_image;
        $this->post(route('admin.pos.items.update', $item), [
            '_method' => 'put',
            'pos_category_id' => $category->id,
            'name' => 'Rice and curry',
            'price' => 1600,
            'is_active' => true,
            'remove_cover_image' => true,
        ])->assertRedirect(route('admin.pos.items.index'));

        $this->assertNull($item->fresh()->cover_image);
        $this->assertSame(1600, $item->fresh()->price);
        Storage::disk('uploads')->assertMissing($old);
    }
}
