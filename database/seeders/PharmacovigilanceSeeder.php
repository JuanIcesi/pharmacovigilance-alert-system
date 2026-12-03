<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Medication;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PharmacovigilanceSeeder extends Seeder
{
    public function run(): void
    {
        $this->createUser();

        $customers = $this->createCustomers();

        $medications = $this->createMedications();

        $this->createOrders($customers, $medications);
    }

    private function createUser(): void
    {
        User::firstOrCreate(
            [
                'username' => 'admin',
            ],
            [
                'name' => 'Pharmacovigilance Administrator',
                'email' => 'admin@example.test',
                'password' => Hash::make('Admin123!'),
                'email_verified_at' => now(),
            ]
        );
    }

    private function createCustomers(): array
    {
        $customers = [
            [
                'name' => 'James Miller',
                'email' => 'james@example.test',
                'phone' => '+1-202-555-0101',
            ],
            [
                'name' => 'Sarah Wilson',
                'email' => 'sarah@example.test',
                'phone' => '+1-202-555-0102',
            ],
            [
                'name' => 'Michael Brown',
                'email' => 'michael@example.test',
                'phone' => '+1-202-555-0103',
            ],
            [
                'name' => 'Emma Davis',
                'email' => 'emma@example.test',
                'phone' => '+1-202-555-0104',
            ],
            [
                'name' => 'Olivia Jones',
                'email' => 'olivia@example.test',
                'phone' => '+1-202-555-0105',
            ],
            [
                'name' => 'Daniel Taylor',
                'email' => 'daniel@example.test',
                'phone' => '+1-202-555-0106',
            ],
        ];

        $records = [];

        foreach ($customers as $customer) {
            $records[] = Customer::firstOrCreate(
                ['email' => $customer['email']],
                $customer
            );
        }

        return $records;
    }

    private function createMedications(): array
    {
        $medications = [
            [
                'name' => 'Sample Medication A',
                'lot_number' => '951357',
            ],
            [
                'name' => 'Sample Medication B',
                'lot_number' => '852369',
            ],
            [
                'name' => 'Sample Medication C',
                'lot_number' => '951357',
            ],
            [
                'name' => 'Sample Medication D',
                'lot_number' => '123456',
            ],
            [
                'name' => 'Sample Medication E',
                'lot_number' => '789456',
            ],
        ];

        $records = [];

        foreach ($medications as $medication) {
            $records[] = Medication::firstOrCreate($medication);
        }

        return $records;
    }

    private function createOrders(
        array $customers,
        array $medications
    ): void {
        $this->createOrder($customers[0], 5, [
            [$medications[0], 2],
            [$medications[1], 1],
            [$medications[2], 1],
        ]);

        $this->createOrder($customers[1], 15, [
            [$medications[0], 1],
        ]);

        $this->createOrder($customers[2], 45, [
            [$medications[0], 2],
        ]);

        $this->createOrder($customers[3], 3, [
            [$medications[1], 1],
            [$medications[4], 2],
        ]);

        $this->createOrder($customers[0], 10, [
            [$medications[0], 1],
        ]);

        $this->createOrder($customers[4], 2, [
            [$medications[3], 3],
        ]);

        $this->createOrder($customers[5], 29, [
            [$medications[2], 1],
        ]);

        $this->createOrder($customers[2], 30, [
            [$medications[0], 1],
        ]);
    }

    private function createOrder(
        Customer $customer,
        int $daysAgo,
        array $items
    ): void {
        $order = Order::firstOrCreate([
            'customer_id' => $customer->id,
            'purchase_date' => today()
                ->subDays($daysAgo)
                ->toDateString(),
        ]);

        foreach ($items as [$medication, $quantity]) {
            $order->items()->firstOrCreate(
                [
                    'medication_id' => $medication->id,
                ],
                [
                    'quantity' => $quantity,
                ]
            );
        }
    }
}