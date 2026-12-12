<?php

namespace Database\Seeders;

use App\Enums\CustomerType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\ProductLocation;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Comment;
use App\Models\Country;
use App\Models\Customer;
use App\Models\HireDetail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Realistic sample data for exploring the admin panel locally.
 *
 * Run with: php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@example.com')->first()
            ?? User::factory()->create(['full_name' => 'Boutique Admin', 'email' => 'admin@example.com']);
        $staff = User::factory()->count(3)->create()->push($admin);

        $categories = collect(['Bridal gowns', 'Bridesmaid dresses', 'Suits', 'Veils', 'Accessories'])
            ->map(fn (string $name): ProductCategory => ProductCategory::query()->firstOrCreate(['name' => $name]));

        $pieces = ['Ivory lace mermaid gown', 'Champagne ball gown', 'Blush A-line gown', 'Satin slip dress', 'Cathedral veil', 'Navy three-piece suit', 'Charcoal tuxedo', 'Pearl tiara', 'Sage chiffon bridesmaid dress', 'Dusty rose bridesmaid dress', 'Off-shoulder tulle gown', 'Beaded sheath gown'];

        $products = collect();

        foreach (range(1, 36) as $index) {
            $products->push(Product::factory()->create([
                'product_category_id' => $categories->random()->id,
                'name' => fake()->randomElement($pieces).' #'.$index,
                'current_location' => fake()->randomElement([...array_fill(0, 5, ProductLocation::InStore), ...array_fill(0, 3, ProductLocation::RentedOut), ProductLocation::AtTailor, ProductLocation::AwaitingCleaning, ProductLocation::TakenForCleaning]),
                'rent_count' => fake()->numberBetween(0, 24),
            ]));
        }

        $defaultCountryId = Country::query()->where('name', config('app.default_country'))->value('id');

        foreach (range(1, 30) as $ignored) {
            $customer = fake()->boolean(85) ? Customer::factory()->create() : Customer::factory()->serviceProvider()->create();
            $customer->emails()->create(['email_address' => fake()->unique()->safeEmail(), 'is_primary' => true]);
            $customer->phones()->create(['country_id' => $defaultCountryId, 'phone' => fake()->numerify('7## ######'), 'is_primary' => true]);

            if ($customer->type === CustomerType::Individual) {
                $customer->update(['about' => fake()->optional()->randomElement(['Wedding in June, prefers lace.', 'Needs alterations at the waist.', 'Referred by a planner.'])]);
            }
        }

        foreach (range(1, 40) as $ignored) {
            $createdAt = fake()->dateTimeBetween('-60 days', 'now');
            $isHire = fake()->boolean(60);

            $order = Order::factory()->create([
                'user_id' => $staff->random()->id,
                'status' => fake()->randomElement(OrderStatus::cases()),
                'total_amount' => 0,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $items = OrderItem::factory()->count(fake()->numberBetween(1, 3))->create([
                'order_id' => $order->id,
                'product_id' => fn () => $products->random()->id,
                'type' => $isHire ? OrderItemType::Hire : OrderItemType::Sale,
                'unit_price' => fn () => fake()->randomElement([150, 220, 300, 450, 600, 900]),
            ]);

            $order->update(['total_amount' => $items->sum(fn (OrderItem $item): float => (float) $item->unit_price * $item->quantity)]);

            if ($isHire) {
                $start = now()->subDays(fake()->numberBetween(-5, 20));
                $end = $start->addDays(fake()->numberBetween(3, 10));

                HireDetail::factory()->create([
                    'order_id' => $order->id,
                    'hire_start_date' => $start,
                    'hire_end_date' => $end,
                    ...($end->isPast() && fake()->boolean(70) ? [
                        'actual_return_date' => $end,
                        'security_deposit_refunded_amount' => 200,
                        'security_deposit_refunded_at' => $end,
                    ] : []),
                    'security_deposit_amount' => 200,
                ]);
            }
        }

        foreach (range(0, 59) as $daysAgo) {
            Transaction::factory()->income()->count(fake()->numberBetween(1, 3))->create([
                'user_id' => $staff->random()->id,
                'transaction_date' => today()->subDays($daysAgo),
                'amount' => fn () => fake()->randomFloat(2, 150, 1400),
                'notes' => fn () => fake()->randomElement(['Gown rental', 'Suit rental', 'Veil sale', 'Deposit', 'Alteration fee']),
            ]);

            if (fake()->boolean(60)) {
                Transaction::factory()->expense()->create([
                    'user_id' => $staff->random()->id,
                    'transaction_date' => today()->subDays($daysAgo),
                    'amount' => fake()->randomFloat(2, 40, 600),
                    'notes' => fake()->randomElement(['Dry cleaning', 'Tailor', 'Fabric', 'Transport', 'Utilities']),
                ]);
            }
        }

        Transaction::factory()->income()->pending()->count(3)->create(['user_id' => $admin->id, 'transaction_date' => today()]);

        $taskTitles = ['Second fitting – ivory gown', 'Collect suits from cleaner', 'Hem bridesmaid dresses', 'Steam cathedral veil', 'Call about late return', 'Restock garment bags', 'Photograph new arrivals', 'Confirm pick-up time', 'Repair beading on sheath gown', 'Refund deposit'];

        foreach (TaskStatus::cases() as $status) {
            foreach (range(0, fake()->numberBetween(2, 4)) as $position) {
                $task = Task::factory()->create([
                    'title' => fake()->randomElement($taskTitles),
                    'status' => $status,
                    'priority' => fake()->randomElement(TaskPriority::cases()),
                    'position' => $position,
                    'created_by' => $admin->id,
                    'assigned_to' => $staff->random()->id,
                    'due_date' => fake()->optional(0.8)->dateTimeBetween('-3 days', '+14 days'),
                    'completed_at' => $status === TaskStatus::Done ? now() : null,
                ]);

                Comment::factory()
                    ->count(fake()->numberBetween(0, 3))
                    ->state(fn (): array => ['user_id' => $staff->random()->id])
                    ->create(['commentable_type' => Task::MORPH_ALIAS, 'commentable_id' => $task->id]);
            }
        }

        $vendorCategories = collect(['Tailoring', 'Dry cleaning', 'Fabric supply', 'Transport'])
            ->map(fn (string $name): VendorCategory => VendorCategory::query()->firstOrCreate(['name' => $name]));

        Vendor::factory()->count(8)->create()->each(
            fn (Vendor $vendor) => $vendor->categories()->sync($vendorCategories->random(fake()->numberBetween(1, 2))->pluck('id')),
        );
        Vendor::factory()->inactive()->create()->categories()->sync([$vendorCategories->first()->id]);
    }
}
