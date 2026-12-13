<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\OnlinePayment;
use App\Models\Order;
use App\Models\PreOrder;
use App\Models\PreOrderPayment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockIn;
use App\Models\StockOpname;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Data demo untuk presentasi (± 1000 baris): katalog bergambar, member, transaksi kasir 90 hari,
 * pesanan online, pre-order, stok masuk/opname, artikel dan chat.
 * Jalankan SEKALI di DB dev: php artisan db:seed --class=DemoDataSeeder
 * Foto produk diambil dari storage/app/public/products/demo/pNN-{0,1,2}.jpg bila ada.
 */
class DemoDataSeeder extends Seeder
{
    private array $codes = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoDataSeeder tidak boleh dijalankan di production (ada akun demo berpassword umum).');
            return;
        }
        if (Customer::where('email', 'like', '%.demo@example.com')->exists()) {
            $this->command?->warn('Data demo sudah ada, dilewati.');
            return;
        }
        mt_srand(20261213);

        DB::transaction(function () {
            $products = $this->catalog();
            $members = $this->members();
            $this->posTransactions($products, $members);
            $this->onlineOrders($products, $members);
            $this->preOrders($products, $members);
            $this->stock($products);
            $this->articles();
            $this->chats($members);
        });
    }

    /* ---------- Katalog ---------- */

    private function catalog(): array
    {
        $brands = [
            'Bandai' => 'Jepang', 'Good Smile Company' => 'Jepang', 'Kotobukiya' => 'Jepang', 'Max Factory' => 'Jepang',
            'Banpresto' => 'Jepang', 'Bandai Spirits' => 'Jepang', 'SEGA' => 'Jepang', 'Taito' => 'Jepang', 'FuRyu' => 'Jepang',
            'Aniplex' => 'Jepang', 'Movic' => 'Jepang', 'Cospa' => 'Jepang', 'God Hand' => 'Jepang', 'Tamiya' => 'Jepang',
            'UNIQLO UT' => 'Jepang', 'Elex Media Komputindo' => 'Indonesia', 'Yen Press' => 'Amerika Serikat',
        ];
        foreach ($brands as $name => $country) {
            Brand::firstOrCreate(['name' => $name], ['country' => $country, 'description' => "Produk resmi {$name}."]);
        }
        $brandIds = Brand::pluck('id', 'name');
        $catIds = Category::pluck('id', 'name');

        $rows = json_decode(file_get_contents(database_path('seeders/data/demo-products.json')), true);
        $products = [];
        foreach ($rows as $i => $r) {
            $type = $r['type'] ?? 'ready_stock';
            $p = Product::firstOrNew(['name' => $r['name']]);
            $p->fill([
                'category_id' => $catIds[$r['cat']],
                'brand_id' => $brandIds[$r['brand']],
                'purchase_price' => $r['buy'],
                'selling_price' => $r['sell'],
                'stock' => $r['stock'],
                'condition' => $r['cond'] ?? 'new',
                'type' => $type,
                'is_published' => true,
                'is_featured' => (bool) ($r['featured'] ?? false),
                'po_deadline' => $type === 'pre_order' ? now()->addDays($r['po_days'] ?? 21)->toDateString() : null,
                'release_estimate' => $r['release'] ?? null,
                'description' => $r['desc'],
            ]);
            if (! $p->exists) {
                $p->created_at = now()->subDays(mt_rand(20, 200));
            }
            $file = fn ($n) => sprintf('products/demo/p%02d-%d.jpg', $r['img'] ?? $i, $n);
            if (Storage::disk('public')->exists($file(0))) {
                $p->image = $file(0);
            }
            $p->save();

            $p->images()->where('path', 'like', 'products/demo/%')->delete();
            foreach ([1, 2] as $n) {
                if (Storage::disk('public')->exists($file($n))) {
                    ProductImage::create(['product_id' => $p->id, 'path' => $file($n), 'sort_order' => $n]);
                }
            }
            $products[] = $p;
        }

        return $products;
    }

    private function members(): array
    {
        $first = ['Rina', 'Bagas', 'Nadia', 'Fajar', 'Salsa', 'Yoga', 'Intan', 'Rafi', 'Citra', 'Adit', 'Dewi', 'Gilang', 'Putri', 'Raka',
            'Anisa', 'Bima', 'Laras', 'Farhan', 'Tiara', 'Reza', 'Melati', 'Hendra', 'Sinta', 'Arya', 'Kirana', 'Daffa', 'Nabila', 'Ilham',
            'Wulan', 'Kevin', 'Aulia', 'Rizal', 'Vina', 'Galih', 'Shafa', 'Teguh', 'Amelia', 'Naufal', 'Febri', 'Zahra'];
        $last = ['Pratama', 'Wijaya', 'Saputra', 'Lestari', 'Hidayat', 'Kusuma', 'Nugroho', 'Permata', 'Santoso', 'Ramadhan', 'Maharani',
            'Firmansyah', 'Utami', 'Setiawan', 'Anggraini', 'Gunawan', 'Puspita', 'Kurniawan', 'Safitri', 'Halim'];
        $cities = ['Jakarta Selatan', 'Jakarta Barat', 'Depok', 'Bekasi', 'Tangerang Selatan', 'Bogor', 'Bandung', 'Cimahi', 'Surabaya',
            'Malang', 'Yogyakarta', 'Semarang', 'Solo', 'Medan', 'Makassar', 'Denpasar', 'Palembang', 'Balikpapan'];
        $streets = ['Jl. Melati', 'Jl. Kenanga', 'Jl. Merdeka', 'Jl. Sudirman', 'Jl. Diponegoro', 'Jl. Cempaka', 'Jl. Pahlawan', 'Jl. Anggrek'];

        $members = [];
        foreach (range(0, 59) as $n) {
            $fn = $first[$n % count($first)];
            $ln = $last[($n * 7 + intdiv($n, 40)) % count($last)];
            $c = Customer::create([
                'nama' => "$fn $ln",
                'email' => strtolower("$fn.$ln") . ".demo@example.com",
                'telepon' => '08' . mt_rand(11, 59) . mt_rand(1000, 9999) . mt_rand(1000, 9999),
                'alamat' => $streets[mt_rand(0, 7)] . ' No. ' . mt_rand(1, 120) . ', ' . $cities[mt_rand(0, count($cities) - 1)],
            ]);
            $c->forceFill(['created_at' => now()->subDays(mt_rand(5, 210)), 'password' => $n < 20 ? 'member123' : null,
                'terms_accepted_at' => $n < 20 ? now()->subDays(3) : null])->save();
            $members[] = $c;
        }

        return $members;
    }

    /* ---------- Penjualan ---------- */

    private function ready(array $products): array
    {
        return array_values(array_filter($products, fn ($p) => $p->type === 'ready_stock'));
    }

    /** Barang populer lebih sering terjual (bobot sederhana: harga murah & featured). */
    private function pick(array $pool): Product
    {
        $p = $pool[mt_rand(0, count($pool) - 1)];
        if ($p->selling_price > 1500000 && mt_rand(1, 3) > 1) {
            $p = $pool[mt_rand(0, count($pool) - 1)];
        }
        return $p;
    }

    private function invoiceId(Carbon $date): int
    {
        $key = $date->format('Ymd');
        $this->codes['INV'][$key] = ($this->codes['INV'][$key] ?? (int) (Transaction::whereBetween('id', [$key * 10000 + 1, $key * 10000 + 9999])->max('id') % 10000)) + 1;
        return (int) $key * 10000 + $this->codes['INV'][$key];
    }

    private function code(string $model, Carbon $date): string
    {
        $prefix = $model::CODE_PREFIX . '-' . $date->format('Ymd') . '-';
        $key = $prefix;
        $this->codes[$key] = ($this->codes[$key] ?? (int) substr((string) $model::where('code', 'like', $prefix . '%')->max('code'), -4)) + 1;
        return $prefix . str_pad((string) $this->codes[$key], 4, '0', STR_PAD_LEFT);
    }

    private function sale(Carbon $at, ?int $customerId, ?int $userId, array $lines, string $method, string $channel, ?string $note = null, float $discount = 0): Transaction
    {
        $subtotal = array_sum(array_map(fn ($l) => $l[0]->selling_price * $l[1], $lines));
        $total = $subtotal - $discount;
        $paid = $method === 'cash' ? ceil($total / 50000) * 50000 : $total;
        $t = new Transaction();
        $t->forceFill([
            'id' => $this->invoiceId($at), 'date' => $at->toDateString(), 'customer_id' => $customerId, 'user_id' => $userId,
            'subtotal' => $subtotal, 'discount' => $discount, 'total_price' => $total, 'paid_amount' => $paid,
            'change_amount' => $paid - $total, 'payment_method' => $method, 'channel' => $channel, 'keterangan' => $note,
            'created_at' => $at, 'updated_at' => $at,
        ])->save();
        foreach ($lines as [$p, $qty]) {
            $t->transactionDetails()->create([
                'product_id' => $p->id, 'product_name' => $p->name, 'qty' => $qty, 'purchase_price' => $p->purchase_price,
                'unit_price' => $p->selling_price, 'sub_total' => $p->selling_price * $qty, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        return $t;
    }

    private function posTransactions(array $products, array $members): void
    {
        $pool = $this->ready($products);
        $methods = ['cash', 'cash', 'cash', 'qris', 'qris', 'qris', 'debit', 'debit', 'transfer'];
        for ($d = 90; $d >= 0; $d--) {
            $day = now()->subDays($d)->startOfDay();
            $count = $day->isWeekend() ? mt_rand(2, 4) : mt_rand(0, 2);
            if ($d === 0) {
                $count = 4;
            }
            for ($k = 0; $k < $count; $k++) {
                $at = $day->copy()->setTime(mt_rand(10, $d === 0 ? 12 : 20), mt_rand(0, 59), mt_rand(0, 59));
                $lines = [];
                foreach (range(1, mt_rand(1, 10) > 7 ? mt_rand(2, 3) : 1) as $_) {
                    $p = $this->pick($pool);
                    $lines[$p->id] = [$p, $p->selling_price < 200000 ? mt_rand(1, 3) : 1];
                }
                $member = mt_rand(1, 10) > 4 ? $members[mt_rand(0, count($members) - 1)]->id : 1;
                $sub = array_sum(array_map(fn ($l) => $l[0]->selling_price * $l[1], $lines));
                $discount = $member !== 1 && $sub > 1000000 && mt_rand(1, 3) === 1 ? round($sub * 0.05, -3) : 0;
                $this->sale($at, $member, mt_rand(1, 5) === 1 ? 1 : 2, array_values($lines), $methods[mt_rand(0, 8)], 'pos', null, $discount);
            }
        }
    }

    private function onlinePayment(string $payableType, int $payableId, string $purpose, string $method, float $amount, Carbon $at, string $status): void
    {
        $banks = ['bca', 'bni', 'bri', 'mandiri'];
        $bank = $method === 'va' ? $banks[mt_rand(0, 3)] : null;
        OnlinePayment::forceCreate([
            'code' => $this->code(OnlinePayment::class, $at), 'payable_type' => $payableType, 'payable_id' => $payableId,
            'purpose' => $purpose, 'method' => $method, 'bank' => $bank,
            'va_number' => $bank ? '8808' . mt_rand(1000, 9999) . mt_rand(10000000, 99999999) : null,
            'card_brand' => $method === 'card' ? (mt_rand(0, 1) ? 'VISA' : 'MASTERCARD') : null,
            'card_last4' => $method === 'card' ? (string) mt_rand(1000, 9999) : null,
            'amount' => $amount, 'status' => $status, 'expires_at' => $at->copy()->addDay(),
            'paid_at' => in_array($status, ['paid', 'refunded']) ? $at->copy()->addMinutes(mt_rand(3, 90)) : null,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function onlineOrders(array $products, array $members): void
    {
        $pool = $this->ready($products);
        $plan = array_merge(array_fill(0, 26, 'completed'), array_fill(0, 4, 'ready_pickup'), array_fill(0, 4, 'processing'),
            array_fill(0, 3, 'paid'), array_fill(0, 3, 'pending_payment'), array_fill(0, 3, 'cancelled'), array_fill(0, 3, 'expired'));
        $methods = ['qris', 'qris', 'va', 'va', 'card'];
        $n = count($plan);
        foreach ($plan as $k => $status) {
            // pesanan lama sudah selesai, yang baru masih berjalan
            $age = match ($status) {
                'completed' => mt_rand(3, 85), 'cancelled', 'expired' => mt_rand(4, 60),
                'pending_payment' => 0, default => mt_rand(0, 3),
            };
            $at = now()->subDays($age)->setTime(mt_rand(8, 22), mt_rand(0, 59));
            if ($at->isFuture()) {
                $at = now()->subMinutes(mt_rand(20, 200));
            }
            $c = $members[mt_rand(0, count($members) - 1)];
            $lines = [];
            foreach (range(1, mt_rand(1, 10) > 6 ? 2 : 1) as $_) {
                $p = $this->pick($pool);
                $lines[$p->id] = [$p, $p->selling_price < 200000 ? mt_rand(1, 2) : 1];
            }
            $total = array_sum(array_map(fn ($l) => $l[0]->selling_price * $l[1], $lines));
            $method = $methods[mt_rand(0, 4)];
            $paidAt = $at->copy()->addMinutes(mt_rand(5, 120));

            $order = Order::forceCreate([
                'code' => $this->code(Order::class, $at), 'customer_id' => $c->id, 'name' => $c->nama, 'email' => $c->email,
                'phone' => $c->telepon, 'status' => $status, 'total' => $total, 'payment_method' => $method,
                'payment_due_at' => $at->copy()->addDay(),
                'paid_at' => in_array($status, ['paid', 'processing', 'ready_pickup', 'completed']) || $status === 'cancelled' && $k % 2 ? $paidAt : null,
                'ready_at' => in_array($status, ['ready_pickup', 'completed']) ? $paidAt->copy()->addHours(mt_rand(2, 20)) : null,
                'completed_at' => $status === 'completed' ? $paidAt->copy()->addDays(mt_rand(1, 3)) : null,
                'cancelled_at' => $status === 'cancelled' ? $at->copy()->addHours(mt_rand(1, 30)) : null,
                'cancel_reason' => match ($status) { 'cancelled' => 'Dibatalkan atas permintaan pelanggan', 'expired' => 'Tidak dibayar sampai batas waktu', default => null },
                'handled_by' => in_array($status, ['processing', 'ready_pickup', 'completed', 'cancelled']) ? 7 : null,
                'notes' => mt_rand(1, 4) === 1 ? 'Tolong dibungkus bubble wrap, terima kasih.' : null,
                'created_at' => $at, 'updated_at' => $at,
            ]);
            foreach ($lines as [$p, $qty]) {
                $order->items()->create(['product_id' => $p->id, 'product_name' => $p->name, 'qty' => $qty,
                    'unit_price' => $p->selling_price, 'sub_total' => $p->selling_price * $qty, 'created_at' => $at, 'updated_at' => $at]);
            }
            $payStatus = match ($status) {
                'pending_payment' => 'pending', 'expired' => 'expired', 'cancelled' => $order->paid_at ? 'refunded' : 'expired', default => 'paid',
            };
            $this->onlinePayment(Order::class, $order->id, 'order', $method, $total, $at, $payStatus);

            if ($status === 'completed') {
                $t = $this->sale($order->completed_at->copy(), $c->id, 7, array_values($lines), $method, 'online', "Pesanan online {$order->code}");
                $order->forceFill(['transaction_id' => $t->id])->save();
            }
        }
    }

    private function preOrders(array $products, array $members): void
    {
        $po = array_values(array_filter($products, fn ($p) => $p->type === 'pre_order'));
        $arrivedPool = array_values(array_filter($products, fn ($p) => in_array($p->name, ['1/7 Scale Frieren', 'PG Unleashed RX-78-2', 'MG 1/100 Sazabi Ver.Ka', 'S.H.Figuarts Luffy Gear 5', 'figma Link Tears of the Kingdom'])));
        $plan = array_merge(array_fill(0, 13, 'waiting'), array_fill(0, 2, 'pending_payment'), array_fill(0, 2, 'cancelled'),
            array_fill(0, 3, 'arrived'), array_fill(0, 6, 'completed'));
        $methods = ['cash', 'transfer', 'qris', 'debit'];

        foreach ($plan as $status) {
            $c = $members[mt_rand(0, count($members) - 1)];
            $done = in_array($status, ['arrived', 'completed']);
            $p = $done ? $arrivedPool[mt_rand(0, count($arrivedPool) - 1)] : $po[mt_rand(0, count($po) - 1)];
            $qty = $p->selling_price < 1000000 && mt_rand(1, 4) === 1 ? 2 : 1;
            $total = $p->selling_price * $qty;
            $at = now()->subDays($done ? mt_rand(75, 120) : mt_rand(1, 40))->setTime(mt_rand(10, 20), mt_rand(0, 59));
            $online = $status === 'pending_payment' || mt_rand(1, 3) === 1;
            $dp = round($total * (mt_rand(0, 1) ? 0.3 : 0.5), -3);

            $pre = PreOrder::forceCreate([
                'code' => $this->code(PreOrder::class, $at), 'customer_id' => $c->id, 'product_id' => $p->id,
                'user_id' => $online ? null : 2, 'quantity' => $qty, 'unit_price' => $p->selling_price, 'total_price' => $total,
                'paid_amount' => 0, 'order_date' => $at->toDateString(),
                'estimated_arrival' => $done ? $at->copy()->addDays(mt_rand(45, 60))->toDateString() : now()->addDays(mt_rand(30, 110))->toDateString(),
                'status' => $status, 'channel' => $online ? 'online' : 'store',
                'notes' => $status === 'cancelled' ? 'Pelanggan membatalkan, DP dikembalikan sesuai kebijakan toko.' : null,
                'created_at' => $at, 'updated_at' => $at,
            ]);

            $paid = 0;
            if ($status !== 'pending_payment') {
                $payments = [['dp', $dp, $at]];
                if (in_array($status, ['waiting', 'arrived', 'completed']) && mt_rand(1, 2) === 1) {
                    $payments[] = ['installment', round(($total - $dp) / 2, -3), $at->copy()->addDays(mt_rand(10, 25))];
                }
                if ($status === 'completed') {
                    $payments[] = ['settlement', $total - $dp - (isset($payments[1]) ? $payments[1][1] : 0), $at->copy()->addDays(mt_rand(55, 70))];
                }
                foreach ($payments as [$type, $amount, $when]) {
                    $method = $online && $type === 'dp' ? 'qris' : $methods[mt_rand(0, 3)];
                    PreOrderPayment::forceCreate(['pre_order_id' => $pre->id, 'user_id' => $online && $type === 'dp' ? null : 2,
                        'type' => $type, 'amount' => $amount, 'payment_method' => $method, 'paid_at' => $when,
                        'created_at' => $when, 'updated_at' => $when]);
                    if ($online && $type === 'dp') {
                        $this->onlinePayment(PreOrder::class, $pre->id, 'dp', 'qris', $amount, $when, 'paid');
                    }
                    $paid += $amount;
                }
            } else {
                $this->onlinePayment(PreOrder::class, $pre->id, 'dp', 'va', $dp, now()->subHours(mt_rand(1, 10)), 'pending');
            }

            $update = ['paid_amount' => $paid];
            if ($status === 'completed') {
                $when = $at->copy()->addDays(mt_rand(55, 70));
                $t = $this->sale($when, $c->id, 2, [[$p, $qty]], 'cash', 'pos', "Pelunasan pre-order {$pre->code}");
                $update['transaction_id'] = $t->id;
            }
            $pre->forceFill($update)->save();
        }
    }

    /* ---------- Gudang ---------- */

    private function stock(array $products): void
    {
        $suppliers = ['AmiAmi (Impor Jepang)', 'HobbySearch (Impor Jepang)', 'Distributor Gunpla Mangga Dua', 'PT Hobi Nusantara Distribusi', 'Elex Media Komputindo'];
        $plan = array_merge(array_fill(0, 32, 'received'), array_fill(0, 4, 'shipped'), array_fill(0, 4, 'ordered'), array_fill(0, 2, 'cancelled'));
        foreach ($plan as $status) {
            $p = $products[mt_rand(0, count($products) - 1)];
            $at = now()->subDays($status === 'received' ? mt_rand(5, 120) : mt_rand(1, 12));
            $supplier = $p->category->name === 'Manga / Light Novel' ? $suppliers[4] : ($p->category->name === 'Gunpla' ? $suppliers[mt_rand(1, 2)] : $suppliers[mt_rand(0, 3) === 2 ? 3 : mt_rand(0, 1)]);
            StockIn::forceCreate([
                'code' => $this->code(StockIn::class, $at), 'product_id' => $p->id, 'user_id' => 6, 'supplier' => $supplier,
                'quantity' => $p->selling_price < 200000 ? mt_rand(10, 40) : mt_rand(2, 8), 'purchase_price' => $p->purchase_price,
                'status' => $status, 'ordered_at' => $at->toDateString(),
                'received_at' => $status === 'received' ? $at->copy()->addDays(mt_rand(3, 14))->setTime(mt_rand(10, 17), 0) : null,
                'notes' => $status === 'cancelled' ? 'Supplier kehabisan stok.' : null,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        $notes = [-2 => 'Dua unit box penyok, dipindah ke barang display.', -1 => 'Satu unit hilang saat display, sudah dilaporkan.', 1 => 'Selisih lebih dari retur yang belum tercatat.'];
        foreach (range(1, 24) as $k) {
            $p = $products[mt_rand(0, count($products) - 1)];
            $diff = [0, 0, 0, 0, 0, -1, -1, 1, -2][mt_rand(0, 8)];
            $at = now()->subDays(mt_rand(1, 60));
            StockOpname::forceCreate([
                'product_id' => $p->id, 'user_id' => 6, 'opname_date' => $at->toDateString(), 'system_stock' => $p->stock + 2,
                'physical_stock' => max(0, $p->stock + 2 + $diff), 'difference' => $diff, 'notes' => $notes[$diff] ?? 'Sesuai.',
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }
    }

    /* ---------- Konten ---------- */

    private function articles(): void
    {
        $cat = ArticleCategory::pluck('id', 'name');
        $author = 8; // akun sosmed
        $new = [
            ['Jadwal Rilis Nendoroid Desember 2026 yang Sudah Bisa Di-PO', 'Info Toko', 'a1', true, 3, 'Daftar nendoroid yang masuk gudang bulan ini dan cara amankan slot pre-order sebelum kuota habis.'],
            ['Panduan Grade Gunpla: EG, HG, RG, MG, sampai PG', 'Gunpla', 'a2', false, 9, 'Bingung mulai dari grade apa? Ini bedanya tiap grade dari tingkat kesulitan sampai harga.'],
            ['Review POP UP PARADE Anya Forger: Murah tapi Rapi', 'Review', 'a3', false, 14, 'Figure 15 cm dengan harga di bawah 600 ribu. Kami cek cat, proporsi, dan kemasannya.'],
            ['Cara Panel Lining Gunpla untuk Pemula', 'Tips & Tutorial', 'a4', false, 20, 'Tiga cara panel lining: spidol, cairan enamel, dan pensil. Mana yang paling cocok buat kamu?'],
            ['Frieren Season 2 dan Lonjakan Permintaan Merchandise', 'Anime', 'a5', false, 26, 'Sejak season 2 diumumkan, figure dan komik Frieren jadi barang paling dicari di toko.'],
            ['Liputan Event Comifuro: Booth KZ Hobby Store', 'Event', 'a6', false, 33, 'Dua hari penuh di Comifuro: lucky draw, diskon member, dan rakit gunpla bareng.'],
            ['Komik Lokal vs Impor: Mana yang Lebih Worth It?', 'Manga & Light Novel', 'a7', false, 41, 'Membandingkan terjemahan, kualitas cetak, dan harga komik terbitan lokal dengan edisi impor.'],
            ['Tips Menyimpan Figure agar Tidak Menguning', 'Hobi & Koleksi', 'a8', false, 48, 'Sinar matahari dan kelembapan adalah musuh utama figure PVC. Begini cara menyimpannya.'],
        ];
        $body = fn ($lead) => "<p>{$lead}</p><h2>Yang perlu kamu tahu</h2><p>Tim KZ Hobby Store merangkum informasi ini dari pengalaman melayani kolektor setiap hari. Kalau masih ada pertanyaan, langsung saja tanya lewat fitur chat di website.</p><h2>Rekomendasi dari toko</h2><ul><li>Cek stok dan status pre-order di halaman katalog.</li><li>Gunakan akun member supaya riwayat pesanan tersimpan.</li><li>Ikuti artikel terbaru untuk info rilis dan promo.</li></ul><p>Sampai jumpa di toko!</p>";
        foreach ($new as [$title, $category, $cover, $pinned, $days, $excerpt]) {
            $a = Article::firstOrCreate(['title' => $title], [
                'article_category_id' => $cat[$category] ?? null, 'excerpt' => $excerpt, 'body' => $body($excerpt),
                'status' => 'published', 'is_pinned' => $pinned, 'published_at' => now()->subDays($days)->setTime(9, 0), 'user_id' => $author,
            ]);
            $this->cover($a, $cover);
        }
        Article::firstOrCreate(['title' => 'Draft: Katalog Natal & Tahun Baru 2027'], [
            'article_category_id' => $cat['Info Toko'] ?? null, 'excerpt' => 'Draft promo akhir tahun, menunggu konfirmasi harga.',
            'body' => '<p>Draft promo akhir tahun.</p>', 'status' => 'draft', 'user_id' => $author,
        ]);
        if (Article::where('is_pinned', true)->count() > 1) {
            Article::where('is_pinned', true)->where('title', '!=', $new[0][0])->update(['is_pinned' => false]);
        }
        // artikel lama ikut dapat sampul & angka baca
        foreach (Article::whereNull('cover')->where('status', 'published')->get() as $k => $a) {
            $this->cover($a, 'b' . ($k + 1));
        }
        foreach (Article::where('status', 'published')->get() as $a) {
            $a->forceFill(['views' => mt_rand(80, 1600)])->saveQuietly();
        }
    }

    private function cover(Article $a, string $name): void
    {
        $path = "articles/demo/{$name}.jpg";
        if (Storage::disk('public')->exists($path)) {
            $a->forceFill(['cover' => $path])->saveQuietly();
        }
    }

    private function chats(array $members): void
    {
        $threads = [
            [['customer', 'Halo kak, Nendoroid Frieren masih ready?'], ['staff', 'Halo kak, masih ready 6 pcs ya. Mau diambil di toko atau checkout online?'], ['customer', 'Checkout online aja kak, nanti ambil di toko.'], ['staff', 'Siap kak, ditunggu pesanannya 🙏']],
            [['customer', 'Kak PO Strike Freedom 2.0 DP-nya berapa?'], ['staff', 'DP minimal 30% kak, sisanya dilunasi saat barang tiba (estimasi Feb 2027).']],
            [['customer', 'Pesanan saya sudah bisa diambil belum ya?'], ['staff', 'Sudah kak, status pesanan sudah "Siap Diambil". Tunjukkan kode pesanan ke kasir ya.'], ['customer', 'Oke makasih kak!']],
            [['customer', 'Ada nipper God Hand kak?'], ['staff', 'Ada kak, SPN-120 ready 5 pcs. Cocok buat finishing gunpla.']],
        ];
        foreach ($threads as $k => $msgs) {
            $c = $members[$k * 3];
            $at = now()->subHours(($k + 1) * 7);
            $conv = Conversation::create(['customer_id' => $c->id, 'last_message_at' => $at->copy()->addMinutes(count($msgs) * 4)]);
            foreach ($msgs as $i => [$who, $text]) {
                $when = $at->copy()->addMinutes($i * 4);
                ChatMessage::forceCreate(['conversation_id' => $conv->id, 'sender_type' => $who, 'user_id' => $who === 'staff' ? 7 : null,
                    'body' => $text, 'read_at' => $k === 0 && $i === count($msgs) - 1 ? null : $when, 'created_at' => $when, 'updated_at' => $when]);
            }
        }
    }
}
