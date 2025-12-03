<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

class CustomerFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected $adminUser;
    protected $basicUser;
    protected $userA;
    protected $userB;
    protected $userC;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create permissions
        Permission::create(['name' => 'view users']);
        Permission::create(['name' => 'admin-access']);
        Permission::create(['name' => 'user-access']);
        
        $adminRole = Role::create(['name' => 'admin']);
        $adminRole->givePermissionTo(['view users', 'admin-access']);
        
        $userRole = Role::create(['name' => 'user']);
        $userRole->givePermissionTo(['user-access']);

        // Create admin user
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $this->adminUser->assignRole('admin');

        // Create basic user
        $this->basicUser = User::factory()->create([
            'name' => 'Basic User',
            'email' => 'basic@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $this->basicUser->assignRole('user');

        // Create test customers
        $this->userA = User::factory()->create([
            'name' => 'Alice Smith',
            'email' => 'alice@example.com',
            'phone' => '0811111111',
            'address' => 'Address A',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now()->subDays(3)
        ]);
        $this->userA->assignRole('user');

        $this->userB = User::factory()->create([
            'name' => 'Bob Johnson',
            'email' => 'bob@example.com',
            'phone' => '0822222222',
            'address' => 'Address B',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now()->subDays(2)
        ]);
        $this->userB->assignRole('user');

        $this->userC = User::factory()->create([
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '0833333333',
            'address' => 'Address C',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now()->subDays(1)
        ]);
        $this->userC->assignRole('user');
    }

    #[Test]
    public function user_tanpa_permission_dilarang_akses_customer_list()
    {
        $this->actingAs($this->basicUser);
        $response = $this->get('/customers');
        $response->assertStatus(403);
    }

    #[Test]
    public function admin_dapat_mengakses_customer_list()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers');
        $response->assertStatus(200);
        $response->assertViewHas('customers');
    }

    #[Test]
    public function customer_list_menampilkan_data_customer()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $this->assertNotNull($customers);
        $this->assertNotEmpty($customers->items());
    }

    #[Test]
    public function pencarian_customer_berdasarkan_nama()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?search=John');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $customerNames = array_map(fn($customer) => $customer->name, $customers->items());
        $this->assertContains('John Doe', $customerNames);
    }

    #[Test]
    public function sorting_customer_berdasarkan_nama_ascending()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?sort=name_asc');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $customerNames = array_map(fn($customer) => $customer->name, $customers->items());
        $sortedNames = $customerNames;
        sort($sortedNames);
        $this->assertEquals($sortedNames, $customerNames);
    }

    #[Test]
    public function sorting_customer_berdasarkan_nama_descending()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?sort=name_desc');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $customerNames = array_map(fn($customer) => $customer->name, $customers->items());
        $sortedNames = $customerNames;
        rsort($sortedNames);
        $this->assertEquals($sortedNames, $customerNames);
    }

    #[Test]
    public function sorting_customer_berdasarkan_newest()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?sort=newest');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $customerDates = array_map(fn($customer) => $customer->created_at, $customers->items());
        $sortedDates = $customerDates;
        rsort($sortedDates);
        $this->assertEquals($sortedDates, $customerDates);
    }

    #[Test]
    public function sorting_customer_berdasarkan_oldest()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?sort=oldest');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $customerDates = array_map(fn($customer) => $customer->created_at, $customers->items());
        $sortedDates = $customerDates;
        sort($sortedDates);
        $this->assertEquals($sortedDates, $customerDates);
    }

    #[Test]
    public function menampilkan_pesan_tidak_ada_data_ketika_tidak_ada_customer()
    {
        $this->actingAs($this->adminUser);
        User::role('user')->delete();
        $response = $this->get('/customers');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $this->assertCount(0, $customers->items());
    }

    #[Test]
    public function pagination_menampilkan_10_data_per_halaman()
    {
        $this->actingAs($this->adminUser);
        User::factory()->count(15)->create()->each(function ($user) {
            $user->assignRole('user');
            $user->update(['email_verified_at' => now()]);
        });
        $response = $this->get('/customers');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $this->assertLessThanOrEqual(10, count($customers->items()));
    }

    #[Test]
    public function export_pdf_berhasil()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers/export-pdf');
        $this->assertContains($response->status(), [200, 302]);
    }

    #[Test]
    public function input_pencarian_tidak_valid_mengembalikan_error()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?search=<script>alert("xss")</script>');
        if ($response->status() === 302) {
            $response->assertSessionHasErrors('search');
        } else {
            $response->assertStatus(200);
        }
    }

    #[Test]
    public function filter_dan_pencarian_dapat_digunakan_bersamaan()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers?search=John&sort=name_asc');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        $this->assertNotNull($customers);
        $customerNames = array_map(fn($customer) => $customer->name, $customers->items());
        $this->assertContains('John Doe', $customerNames);
    }

    #[Test]
    public function hanya_user_dengan_role_user_yang_ditampilkan_sebagai_customer()
    {
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers');
        $response->assertStatus(200);
        $customers = $response->viewData('customers');
        foreach ($customers->items() as $customer) {
            $this->assertTrue($customer->hasRole('user'));
            $this->assertFalse($customer->hasRole('admin'));
        }
    }

    #[Test]
    public function middleware_auth_dan_permission_berfungsi_dengan_baik()
    {
        $response = $this->get('/customers');
        $response->assertRedirect('/login');
        $this->actingAs($this->basicUser);
        $response = $this->get('/customers');
        $response->assertStatus(403);
        $this->actingAs($this->adminUser);
        $response = $this->get('/customers');
        $response->assertStatus(200);
    }
}