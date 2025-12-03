<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfileFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected $adminUser;
    protected $basicUser;

    protected function setUp(): void
    {
        parent::setUp();

        // 🔹 Setup permissions dan roles
        Permission::create(['name' => 'admin-access']);
        Permission::create(['name' => 'user-access']);
        Permission::create(['name' => 'manage profile']);
        Permission::create(['name' => 'delete profile']);

        $adminRole = Role::create(['name' => 'admin']);
        $adminRole->givePermissionTo(['admin-access', 'manage profile', 'delete profile']);

        $userRole = Role::create(['name' => 'user']);
        $userRole->givePermissionTo(['user-access', 'manage profile']);

        // 🔹 Buat user admin
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $this->adminUser->assignRole('admin');

        // 🔹 Buat user biasa
        $this->basicUser = User::factory()->create([
            'name' => 'Basic User',
            'email' => 'basic@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $this->basicUser->assignRole('user');

        Storage::fake('public');
    }

    /** TC001: Menampilkan halaman edit profil */
    public function test_tampil_halaman_edit_profile()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/profile');
        $response->assertStatus(200);
        $response->assertViewHas('user');
    }

    /** TC002: Update profil tanpa foto */
    public function test_update_profile_tanpa_foto()
    {
        $this->actingAs($this->adminUser);

        $response = $this->patch('/profile', [
            'name' => 'John Doe',
            'email' => 'john@mail.com',
            'phone' => '081234567890',
            'address' => 'Bandung',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertDatabaseHas('users', ['email' => 'john@mail.com']);
    }

    /** TC003: Update profil dengan foto valid */
    public function test_update_profile_dengan_foto_valid()
    {
        $this->actingAs($this->adminUser);

        $file = UploadedFile::fake()->image('photo.jpg', 500, 500)->size(1024);

        $response = $this->patch('/profile', [
            'name' => 'John Doe',
            'email' => 'john@mail.com',
            'phone' => '081234567890',
            'address' => 'Bandung',
            'profile_photo' => $file,
        ]);

        $response->assertRedirect(route('profile.edit'));

        $folderName = 'user-' . $this->adminUser->id;
       $this->assertTrue(Storage::disk('public')->exists('profile_photos/' . $file->hashName()));
    }

    /** TC004: Upload file bukan gambar */
    public function test_upload_file_bukan_gambar()
    {
        $this->actingAs($this->adminUser);
        $file = UploadedFile::fake()->create('file.txt', 100);

        $response = $this->patch('/profile', [
            'name' => 'John Doe',
            'email' => 'john@mail.com',
            'phone' => '081234567890',
            'profile_photo' => $file,
        ]);

        $response->assertSessionHasErrors('profile_photo');
    }

    /** TC005: Update email baru */
    public function test_update_email_baru()
    {
        $this->actingAs($this->adminUser);

        $response = $this->patch('/profile', [
            'name' => 'Admin User',
            'email' => 'baru@mail.com',
            'phone' => '081234567890',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertDatabaseHas('users', ['email' => 'baru@mail.com']);
    }

    /** TC006: Nomor telepon duplikat */
    public function test_nomor_telepon_duplikat()
    {
        User::factory()->create(['phone' => '081234567890']);
        $this->actingAs($this->adminUser);

        $response = $this->patch('/profile', [
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'phone' => '081234567890',
        ]);

        $response->assertSessionHasErrors('phone');
        
    }

    /** TC007: Email tidak valid */
    public function test_email_tidak_valid()
    {
        $this->actingAs($this->adminUser);

        $response = $this->patch('/profile', [
            'name' => 'Admin User',
            'email' => 'invalid_email',
            'phone' => '081234567890',
        ]);

        $response->assertSessionHasErrors('email');
    }

    /** TC008: Hapus akun dengan password benar */
    public function test_hapus_akun_password_benar()
    {
        $this->actingAs($this->adminUser);

        $response = $this->delete('/profile', [
            'password' => 'password',
        ]);

        $response->assertRedirect('/');
        $this->assertDatabaseMissing('users', ['id' => $this->adminUser->id]);
    }

    /** TC009: Hapus akun dengan password salah */
    public function test_hapus_akun_password_salah()
    {
        $this->actingAs($this->adminUser);

        $response = $this->delete('/profile', [
            'password' => 'wrongpassword',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertDatabaseHas('users', ['id' => $this->adminUser->id]);
    }

    /** TC010: Hapus foto profil dengan foto aktif */
    public function test_hapus_foto_profile_dengan_foto_aktif()
    {
        $this->actingAs($this->adminUser);
        $file = UploadedFile::fake()->image('avatar.jpg');
        $folderName = 'user-' . $this->adminUser->id;
        $path = $file->store("profile-photos/{$folderName}", 'public');

        $this->adminUser->update(['profile_photo' => $path]);

        $response = $this->delete('/profile/profile-photos');

        $response->assertJson(['success' => true]);
        $this->assertNull($this->adminUser->fresh()->profile_photo);
    }

    /** TC011: Hapus foto tanpa ada foto sebelumnya */
    public function test_hapus_foto_tanpa_foto_sebelumnya()
    {
        $this->actingAs($this->adminUser);
        $this->adminUser->update(['profile_photo' => null]);

        $response = $this->delete('/profile/profile-photos');

        $response->assertJson([
            'success' => false,
            'message' => 'Tidak ada foto profil yang bisa dihapus',
        ]);
    }

    /** TC012: Error saat menghapus foto */
    public function test_error_saat_hapus_foto_profile()
    {
        $this->actingAs($this->adminUser);

        $this->adminUser->update(['profile_photo' => 'profile-photos/user-1/old.jpg']);
        Storage::shouldReceive('delete')->andThrow(new \Exception('Storage error'));

        $response = $this->delete('/profile/profile-photos');
        $response->assertStatus(500);
    }

    /** TC013: Validasi nama kosong */
    public function test_validasi_nama_kosong()
    {
        $this->actingAs($this->adminUser);
        $response = $this->patch('/profile', ['name' => '']);
        $response->assertSessionHasErrors('name');
    }

    /** TC014: Format telepon tidak valid */
    public function test_format_telepon_tidak_valid()
    {
        $this->actingAs($this->adminUser);
        $response = $this->patch('/profile', ['phone' => 'abc123']);
        $response->assertSessionHasErrors('phone');
    }

    /** TC015: Address melebihi batas karakter */
    public function test_address_melebihi_batas()
    {
        $this->actingAs($this->adminUser);
        $response = $this->patch('/profile', [
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'phone' => '081234567890',
            'address' => str_repeat('a', 501),
        ]);
        $response->assertSessionHasErrors('address');
    }
}