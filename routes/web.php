<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

$ensureDb = function (): void {
       if (config('database.default') === 'mysql') {
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $cfg = config('database.connections.mysql');
            $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4";
            $pdo = new \PDO($dsn, $cfg['username'], $cfg['password'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]);
            $dbName = str_replace('`', '``', $cfg['database']);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            DB::purge('mysql');
        }
    }

    if (! Schema::hasTable('clients')) {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('cars')) {
        Schema::create('cars', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('price');
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('orders')) {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('car_order')) {
        Schema::create('car_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('car_id')->constrained('cars')->cascadeOnDelete();
            $table->unique(['order_id', 'car_id']);
        });
    }

    if (DB::table('clients')->count() === 0 && DB::table('cars')->count() === 0) {
        $now = now();

        $c1 = DB::table('clients')->insertGetId(['name' => 'Александр Петров', 'email' => 'alex@mail.ru', 'created_at' => $now, 'updated_at' => $now]);
        $c2 = DB::table('clients')->insertGetId(['name' => 'Елена Смирнова', 'email' => 'elena@gmail.com', 'created_at' => $now, 'updated_at' => $now]);
        $c3 = DB::table('clients')->insertGetId(['name' => 'Дмитрий Волков', 'email' => 'dmitry@yandex.ru', 'created_at' => $now, 'updated_at' => $now]);
        $c4 = DB::table('clients')->insertGetId(['name' => 'Иван Сидоров', 'email' => 'ivan@mail.ru', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('clients')->insert(['name' => 'Ольга Кузнецова', 'email' => 'olga@inbox.ru', 'created_at' => $now, 'updated_at' => $now]);

        $vesta = DB::table('cars')->insertGetId(['name' => 'Lada Vesta', 'price' => 1500000, 'created_at' => $now, 'updated_at' => $now]);
        $camry = DB::table('cars')->insertGetId(['name' => 'Toyota Camry', 'price' => 3800000, 'created_at' => $now, 'updated_at' => $now]);
        $bmw = DB::table('cars')->insertGetId(['name' => 'BMW X5', 'price' => 9500000, 'created_at' => $now, 'updated_at' => $now]);
        $g63 = DB::table('cars')->insertGetId(['name' => 'Mercedes-Benz G63 AMG', 'price' => 26000000, 'created_at' => $now, 'updated_at' => $now]);
        $porsche = DB::table('cars')->insertGetId(['name' => 'Porsche 911 Turbo S', 'price' => 32000000, 'created_at' => $now, 'updated_at' => $now]);
        $rolls = DB::table('cars')->insertGetId(['name' => 'Rolls-Royce Cullinan', 'price' => 65000000, 'created_at' => $now, 'updated_at' => $now]);

        $o1 = DB::table('orders')->insertGetId(['client_id' => $c1, 'created_at' => $now, 'updated_at' => $now]);
        $o2 = DB::table('orders')->insertGetId(['client_id' => $c1, 'created_at' => $now, 'updated_at' => $now]);
        $o3 = DB::table('orders')->insertGetId(['client_id' => $c2, 'created_at' => $now, 'updated_at' => $now]);
        $o4 = DB::table('orders')->insertGetId(['client_id' => $c3, 'created_at' => $now, 'updated_at' => $now]);
        $o5 = DB::table('orders')->insertGetId(['client_id' => $c3, 'created_at' => $now, 'updated_at' => $now]);
        $o6 = DB::table('orders')->insertGetId(['client_id' => $c3, 'created_at' => $now, 'updated_at' => $now]);
        $o7 = DB::table('orders')->insertGetId(['client_id' => $c4, 'created_at' => $now, 'updated_at' => $now]);

        DB::table('car_order')->insert([
            ['order_id' => $o1, 'car_id' => $camry],
            ['order_id' => $o1, 'car_id' => $vesta],
            ['order_id' => $o2, 'car_id' => $bmw],
            ['order_id' => $o3, 'car_id' => $rolls],
            ['order_id' => $o3, 'car_id' => $g63],
            ['order_id' => $o4, 'car_id' => $vesta],
            ['order_id' => $o5, 'car_id' => $camry],
            ['order_id' => $o6, 'car_id' => $porsche],
            ['order_id' => $o7, 'car_id' => $vesta],
        ]);
    }
};

Route::get('/', function () use ($ensureDb) {
    $ensureDb();

    $rub = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' ₽';

    $clients = DB::table('clients')->get()->keyBy('id');
    $cars = DB::table('cars')->get()->keyBy('id');
    $orders = DB::table('orders')->orderByDesc('id')->get();
    $orderItems = DB::table('car_order')->get()->groupBy('order_id');

    // 2. Каждый заказ: список машин и сумма за конкретный раз
    $ordersStats = $orders->map(function ($order) use ($clients, $cars, $orderItems) {
        $items = $orderItems->get($order->id, collect());
        $orderCars = $items->map(fn ($i) => $cars->get($i->car_id))->filter();

        return (object) [
            'id' => $order->id,
            'client_id' => $order->client_id,
            'client_name' => $clients->get($order->client_id)?->name ?? 'Неизвестный',
            'car_names' => $orderCars->pluck('name')->join(', '),
            'total_sum' => $orderCars->sum('price'),
        ];
    });

    // 1. Список людей и сколько раз каждый покупал
    $ordersByClient = $ordersStats->groupBy('client_id');
    $clientsStats = $clients->values()->map(function ($client) use ($ordersByClient) {
        $clientOrders = $ordersByClient->get($client->id, collect());

        return (object) [
            'id' => $client->id,
            'name' => $client->name,
            'email' => $client->email,
            'orders_count' => $clientOrders->count(),
            'total_spent' => $clientOrders->sum('total_sum'),
        ];
    })->sortBy([
        ['orders_count', 'desc'],
        ['name', 'asc'],
    ])->values();

    // 3. Топ-3 самых жирных клиента
    $topClients = $clientsStats->sortByDesc('total_spent')->take(3)->values();

    // 4. Средний чек
    $avgCheckFmt = $rub($ordersStats->count() > 0 ? $ordersStats->avg('total_sum') : 0);

    // 5. Самая дорогая машина ("золотой спорткар")
    $mostExpensiveCar = $cars->sortByDesc('price')->first();
    $goldCarHtml = $mostExpensiveCar
        ? '<div class="kpi-val">' . e($mostExpensiveCar->name) . '</div><div class="kpi-sub">Цена: <strong>' . $rub($mostExpensiveCar->price) . '</strong></div>'
        : '<div class="kpi-val">Пока нет машин</div>';

    $alertHtml = '';
    if (session('success')) {
        $alertHtml .= '<div class="alert ok">' . e(session('success')) . '</div>';
    }
    if ($errBag = session('errors')) {
        foreach ($errBag->all() as $err) {
            $alertHtml .= '<div class="alert err">' . e($err) . '</div>';
        }
    }

    $clientsRows = '';
    foreach ($clientsStats as $c) {
        $badge = match (true) {
            $c->orders_count >= 2 => '<span class="badge vip">' . $c->orders_count . ' (Постоянный)</span>',
            $c->orders_count === 1 => '<span class="badge reg">1 (Случайный)</span>',
            default => '<span class="badge zero">0</span>',
        };
        $clientsRows .= '<tr><td><strong>' . e($c->name) . '</strong></td><td>' . e($c->email) . '</td><td>' . $badge . '</td></tr>';
    }

    $topRows = '';
    foreach ($topClients as $i => $tc) {
        $topRows .= '<tr><td>#' . ($i + 1) . '</td><td><strong>' . e($tc->name) . '</strong><br><small>' . e($tc->email) . '</small></td><td><strong>' . $rub($tc->total_spent) . '</strong></td></tr>';
    }

    $ordersRows = '';
    foreach ($ordersStats as $o) {
        $names = $o->car_names !== '' ? e($o->car_names) : '-';
        $ordersRows .= '<tr><td>#' . $o->id . '</td><td><strong>' . e($o->client_name) . '</strong></td><td>' . $names . '</td><td><strong>' . $rub($o->total_sum) . '</strong></td></tr>';
    }

    $clientOptions = '';
    foreach ($clients->sortBy('name') as $c) {
        $clientOptions .= '<option value="' . $c->id . '">' . e($c->name) . '</option>';
    }

    $carCheckboxes = '';
    foreach ($cars->sortBy('price') as $car) {
        $carCheckboxes .= '<label><input type="checkbox" name="car_ids[]" value="' . $car->id . '"> ' . e($car->name) . ' (' . $rub($car->price) . ')</label>';
    }

    $csrf = csrf_token();

    return response(<<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Автосалон - Панель бизнесмена</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f4f6f9; color: #1f2937; padding: 24px; line-height: 1.5; }
        .wrap { max-width: 1150px; margin: 0 auto; }
        h1 { font-size: 28px; margin-bottom: 6px; }
        h2 { font-size: 18px; margin-bottom: 12px; }
        .sub { color: #6b7280; margin-bottom: 20px; }
        .alert { padding: 11px 15px; border-radius: 8px; margin-bottom: 16px; font-weight: 500; }
        .alert.ok { background: #d1fae5; color: #065f46; }
        .alert.err { background: #fee2e2; color: #991b1b; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.04); margin-bottom: 18px; }
        .blue { border-left: 4px solid #3b82f6; }
        .gold { border-left: 4px solid #f59e0b; }
        .kpi-title { font-size: 12px; text-transform: uppercase; letter-spacing: 0.4px; color: #6b7280; margin-bottom: 6px; }
        .kpi-val { font-size: 26px; font-weight: 700; color: #111827; }
        .kpi-sub { font-size: 14px; color: #4b5563; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        th { background: #f9fafb; font-weight: 600; color: #374151; }
        small { color: #6b7280; }
        .badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .vip { background: #fef3c7; color: #92400e; }
        .reg { background: #dbeafe; color: #1e40af; }
        .zero { background: #f3f4f6; color: #6b7280; }
        input, select, button { width: 100%; padding: 9px 11px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; margin-bottom: 10px; font-family: inherit; }
        button { background: #111827; color: #fff; font-weight: 600; border: none; cursor: pointer; }
        button:hover { background: #374151; }
        .boxes { max-height: 130px; overflow-y: auto; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px; margin-bottom: 10px; }
        .boxes label { display: flex; align-items: center; gap: 8px; font-size: 13px; margin-bottom: 6px; cursor: pointer; }
        .boxes input { width: auto; margin: 0; }
        @media (max-width: 800px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Автосалон - Учёт и аналитика</h1>
    <p class="sub">Все 5 показателей на Laravel (работает офлайн, автосоздание таблиц и данных)</p>
    {$alertHtml}

    <div class="grid-2">
        <div class="card blue">
            <div class="kpi-title">4. Средний чек одного заказа</div>
            <div class="kpi-val">{$avgCheckFmt}</div>
            <div class="kpi-sub">Средняя сумма за одну покупку</div>
        </div>
        <div class="card gold">
            <div class="kpi-title">5. Самая дорогая машина ("золотой спорткар")</div>
            {$goldCarHtml}
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>1. Люди и количество покупок</h2>
            <table>
                <thead><tr><th>Клиент</th><th>Почта</th><th>Покупок</th></tr></thead>
                <tbody>{$clientsRows}</tbody>
            </table>
        </div>
        <div class="card">
            <h2>3. Топ-3 самых жирных клиента</h2>
            <table>
                <thead><tr><th>#</th><th>Клиент</th><th>Оставил денег</th></tr></thead>
                <tbody>{$topRows}</tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>2. Все заказы и их суммы</h2>
        <table>
            <thead><tr><th>ID</th><th>Клиент</th><th>Машины в заказе</th><th>Сумма заказа</th></tr></thead>
            <tbody>{$ordersRows}</tbody>
        </table>
    </div>

    <div class="grid-3">
        <div class="card">
            <h2>+ Добавить клиента</h2>
            <form method="POST" action="/clients">
                <input type="hidden" name="_token" value="{$csrf}">
                <input type="text" name="name" placeholder="Имя" required>
                <input type="email" name="email" placeholder="Почта" required>
                <button type="submit">Сохранить</button>
            </form>
        </div>
        <div class="card">
            <h2>+ Добавить машину</h2>
            <form method="POST" action="/cars">
                <input type="hidden" name="_token" value="{$csrf}">
                <input type="text" name="name" placeholder="Название машины" required>
                <input type="number" name="price" placeholder="Цена в рублях" min="1" required>
                <button type="submit">Добавить</button>
            </form>
        </div>
        <div class="card">
            <h2>+ Оформить заказ</h2>
            <form method="POST" action="/orders">
                <input type="hidden" name="_token" value="{$csrf}">
                <select name="client_id" required>
                    <option value="">Выберите клиента...</option>
                    {$clientOptions}
                </select>
                <div class="boxes">{$carCheckboxes}</div>
                <button type="submit">Оформить</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
HTML);
});

Route::post('/clients', function (Request $request) use ($ensureDb) {
    $ensureDb();
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255|unique:clients,email',
    ], [
        'email.unique' => 'Клиент с такой почтой уже есть.',
    ]);
    DB::table('clients')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

    return redirect('/')->with('success', 'Клиент добавлен!');
});

Route::post('/cars', function (Request $request) use ($ensureDb) {
    $ensureDb();
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'price' => 'required|integer|min:1',
    ]);
    DB::table('cars')->insert($data + ['created_at' => now(), 'updated_at' => now()]);

    return redirect('/')->with('success', 'Машина добавлена!');
});

Route::post('/orders', function (Request $request) use ($ensureDb) {
    $ensureDb();
    $data = $request->validate([
        'client_id' => 'required|exists:clients,id',
        'car_ids' => 'required|array|min:1',
        'car_ids.*' => 'integer|exists:cars,id',
    ], [
        'car_ids.required' => 'Отметьте хотя бы одну машину.',
    ]);

    DB::transaction(function () use ($data) {
        $orderId = DB::table('orders')->insertGetId([
            'client_id' => $data['client_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rows = array_map(
            fn ($carId) => ['order_id' => $orderId, 'car_id' => (int) $carId],
            array_unique($data['car_ids'])
        );
        DB::table('car_order')->insert($rows);
    });

    return redirect('/')->with('success', 'Заказ оформлен!');
});
