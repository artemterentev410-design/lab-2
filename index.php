<?php
// Подключаемся к встроенной базе данных SQLite (файл создастся сам в этой же папке)
$dbFile = __DIR__ . '/autosalon.sqlite';
$isNewDb = !file_exists($dbFile);

try {
    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Ошибка подключения к БД: " . $e->getMessage());
}

// Если база новая — создаем таблицы и заполняем тестовыми данными
if ($isNewDb) {
    $pdo->exec("
        CREATE TABLE clients (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE
        );

        CREATE TABLE cars (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            price INTEGER NOT NULL
        );

        CREATE TABLE orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id)
        );

        CREATE TABLE order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            car_id INTEGER NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id),
            FOREIGN KEY (car_id) REFERENCES cars(id)
        );
    ");

    // Добавляем тестовых клиентов
    $pdo->exec("
        INSERT INTO clients (name, email) VALUES
        ('Александр Петров', 'alex@mail.ru'),
        ('Елена Смирнова', 'elena@gmail.com'),
        ('Дмитрий Волков', 'dmitry@yandex.ru'),
        ('Иван Сидоров', 'ivan@mail.ru'),
        ('Ольга Кузнецова', 'olga@inbox.ru');
    ");

    // Добавляем тестовые машины
    $pdo->exec("
        INSERT INTO cars (name, price) VALUES
        ('Lada Vesta', 1500000),
        ('Toyota Camry', 3800000),
        ('BMW X5', 9500000),
        ('Mercedes-Benz G63 AMG', 26000000),
        ('Porsche 911 Turbo S', 32000000),
        ('Rolls-Royce Cullinan', 65000000);
    ");

    // Добавляем тестовые заказы (order_id: client_id)
    $pdo->exec("
        INSERT INTO orders (client_id) VALUES (1), (1), (2), (3), (3), (3), (4);
    ");

    // Наполняем заказы машинами (связь многие-ко-многим)
    $pdo->exec("
        INSERT INTO order_items (order_id, car_id) VALUES
        (1, 2), (1, 1),       -- Заказ 1 (Александр): Camry + Vesta
        (2, 3),               -- Заказ 2 (Александр): BMW X5
        (3, 6), (3, 4),       -- Заказ 3 (Елена): Rolls-Royce + G63 AMG
        (4, 1),               -- Заказ 4 (Дмитрий): Vesta
        (5, 2),               -- Заказ 5 (Дмитрий): Camry
        (6, 5),               -- Заказ 6 (Дмитрий): Porsche 911
        (7, 1);               -- Заказ 7 (Иван): Vesta
    ");
}

// Обработка форм добавления (чтобы можно было тестить систему вживую)
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_client' && !empty($_POST['name']) && !empty($_POST['email'])) {
        $stmt = $pdo->prepare("INSERT INTO clients (name, email) VALUES (?, ?)");
        try {
            $stmt->execute([trim($_POST['name']), trim($_POST['email'])]);
            $message = 'Клиент добавлен!';
        } catch (PDOException $e) {
            $message = 'Ошибка: такая почта уже существует.';
        }
    }

    if ($action === 'add_car' && !empty($_POST['name']) && !empty($_POST['price'])) {
        $stmt = $pdo->prepare("INSERT INTO cars (name, price) VALUES (?, ?)");
        $stmt->execute([trim($_POST['name']), (int)$_POST['price']]);
        $message = 'Машина добавлена в автосалон!';
    }

    if ($action === 'add_order' && !empty($_POST['client_id']) && !empty($_POST['car_ids'])) {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO orders (client_id) VALUES (?)");
        $stmt->execute([(int)$_POST['client_id']]);
        $orderId = $pdo->lastInsertId();

        $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, car_id) VALUES (?, ?)");
        foreach ($_POST['car_ids'] as $carId) {
            $itemStmt->execute([$orderId, (int)$carId]);
        }
        $pdo->commit();
        $message = 'Заказ успешно оформлен!';
    }
}

// --- 5 ГЛАВНЫХ ЗАПРОСОВ (ТВОЕ ЗАДАНИЕ) ---

// 1. Список людей и сколько раз каждый покупал
$clientsStats = $pdo->query("
    SELECT c.id, c.name, c.email, COUNT(o.id) AS orders_count
    FROM clients c
    LEFT JOIN orders o ON c.id = o.client_id
    GROUP BY c.id
    ORDER BY orders_count DESC, c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// 2. Каждый заказ: список машин и сумма за конкретный раз
$ordersStats = $pdo->query("
    SELECT 
        o.id AS order_id,
        c.name AS client_name,
        o.created_at,
        GROUP_CONCAT(cars.name, ', ') AS car_names,
        COALESCE(SUM(cars.price), 0) AS total_sum
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN cars ON oi.car_id = cars.id
    GROUP BY o.id
    ORDER BY o.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// 3. Топ-3 самых жирных клиента (кто больше всех денег оставил)
$topClients = $pdo->query("
    SELECT 
        c.name, 
        c.email, 
        COALESCE(SUM(cars.price), 0) AS total_spent
    FROM clients c
    LEFT JOIN orders o ON c.id = o.client_id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN cars ON oi.car_id = cars.id
    GROUP BY c.id
    ORDER BY total_spent DESC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

// 4. Средний чек (на какую сумму в среднем покупают за один заказ)
$avgCheck = $pdo->query("
    SELECT AVG(order_total) AS avg_sum
    FROM (
        SELECT SUM(cars.price) AS order_total
        FROM orders o
        JOIN order_items oi ON o.id = oi.order_id
        JOIN cars ON oi.car_id = cars.id
        GROUP BY o.id
    )
")->fetchColumn() ?: 0;

// 5. Самая дорогая машина в автосалоне
$mostExpensiveCar = $pdo->query("
    SELECT name, price 
    FROM cars 
    ORDER BY price DESC 
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

// Списки для выпадающих меню в формах
$allClients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$allCars = $pdo->query("SELECT id, name, price FROM cars ORDER BY price ASC")->fetchAll(PDO::FETCH_ASSOC);

function money($num) {
    return number_format((float)$num, 0, ',', ' ') . ' ₽';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Автосалон — Панель бизнесмена</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f4f6f9;
            color: #1f2937;
            padding: 24px;
            line-height: 1.5;
        }
        .container { max-width: 1150px; margin: 0 auto; }
        h1 { font-size: 28px; margin-bottom: 8px; }
        .subtitle { color: #6b7280; margin-bottom: 24px; }
        .alert {
            background: #d1fae5; color: #065f46; padding: 12px 16px;
            border-radius: 8px; margin-bottom: 20px; font-weight: 500;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.04);
            margin-bottom: 20px;
        }
        .kpi-title { font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; color: #6b7280; margin-bottom: 8px; }
        .kpi-value { font-size: 26px; font-weight: 700; color: #111827; }
        .kpi-sub { font-size: 14px; color: #4b5563; margin-top: 4px; }
        .gold { border-left: 4px solid #f59e0b; }
        .blue { border-left: 4px solid #3b82f6; }
        h2 { font-size: 18px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        th { background: #f9fafb; font-weight: 600; color: #374151; }
        .badge {
            display: inline-block; padding: 3px 10px; border-radius: 999px;
            font-size: 12px; font-weight: 600;
        }
        .badge-vip { background: #fef3c7; color: #92400e; }
        .badge-regular { background: #dbeafe; color: #1e40af; }
        .badge-zero { background: #f3f4f6; color: #6b7280; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .forms-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        input, select, button {
            width: 100%; padding: 9px 12px; border: 1px solid #d1d5db;
            border-radius: 6px; font-size: 14px; margin-bottom: 10px;
        }
        button {
            background: #111827; color: #fff; font-weight: 600;
            border: none; cursor: pointer; transition: 0.2s;
        }
        button:hover { background: #374151; }
        .car-checkboxes {
            max-height: 120px; overflow-y: auto; border: 1px solid #d1d5db;
            border-radius: 6px; padding: 8px; margin-bottom: 10px;
        }
        .car-checkboxes label {
            display: flex; align-items: center; gap: 8px; font-size: 13px; margin-bottom: 6px; cursor: pointer;
        }
        .car-checkboxes input { width: auto; margin: 0; }
        @media (max-width: 800px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <h1>Автосалон — Учёт и Аналитика</h1>
    <p class="subtitle">Все 5 ключевых показателей в одном месте (работает офлайн на SQLite)</p>

    <?php if ($message): ?>
        <div class="alert"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- KPI: Пункты 4 и 5 -->
    <div class="kpi-grid">
        <div class="card blue">
            <div class="kpi-title">4. Средний чек одного заказа</div>
            <div class="kpi-value"><?= money($avgCheck) ?></div>
            <div class="kpi-sub">Средняя сумма, на которую уходят клиенты</div>
        </div>

        <div class="card gold">
            <div class="kpi-title">5. Самая дорогая машина («Золотой спорткар»)</div>
            <?php if ($mostExpensiveCar): ?>
                <div class="kpi-value"><?= htmlspecialchars($mostExpensiveCar['name']) ?></div>
                <div class="kpi-sub">Цена: <strong><?= money($mostExpensiveCar['price']) ?></strong></div>
            <?php else: ?>
                <div class="kpi-value">Пока нет машин</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Пункты 1 и 3 -->
    <div class="grid-2">
        <div class="card">
            <h2>1. Клиенты и количество покупок</h2>
            <table>
                <thead>
                    <tr>
                        <th>Клиент</th>
                        <th>Email</th>
                        <th>Покупок</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clientsStats as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td>
                                <?php if ($c['orders_count'] >= 2): ?>
                                    <span class="badge badge-vip"><?= $c['orders_count'] ?> (Постоянный)</span>
                                <?php elseif ($c['orders_count'] == 1): ?>
                                    <span class="badge badge-regular">1 (Разовый)</span>
                                <?php else: ?>
                                    <span class="badge badge-zero">0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>3. Топ-3 самых жирных клиента</h2>
            <table>
                <thead>
                    <tr>
                        <th>Место</th>
                        <th>Клиент</th>
                        <th>Оставил денег</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topClients as $i => $tc): ?>
                        <tr>
                            <td>#<?= $i + 1 ?></td>
                            <td>
                                <strong><?= htmlspecialchars($tc['name']) ?></strong><br>
                                <small style="color:#6b7280;"><?= htmlspecialchars($tc['email']) ?></small>
                            </td>
                            <td><strong><?= money($tc['total_spent']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Пункт 2 -->
    <div class="card">
        <h2>2. Все заказы и их суммы</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Клиент</th>
                    <th>Купленные машины</th>
                    <th>Сумма заказа</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ordersStats as $o): ?>
                    <tr>
                        <td>#<?= $o['order_id'] ?></td>
                        <td><strong><?= htmlspecialchars($o['client_name']) ?></strong></td>
                        <td><?= htmlspecialchars($o['car_names'] ?? '—') ?></td>
                        <td><strong><?= money($o['total_sum']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Формы для быстрого тестирования -->
    <div class="forms-grid">
        <div class="card">
            <h2>+ Добавить клиента</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_client">
                <input type="text" name="name" placeholder="Имя (например, Максим Иванов)" required>
                <input type="email" name="email" placeholder="Почта (max@mail.ru)" required>
                <button type="submit">Сохранить клиента</button>
            </form>
        </div>

        <div class="card">
            <h2>+ Добавить машину</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_car">
                <input type="text" name="name" placeholder="Название (например, Ferrari F8)" required>
                <input type="number" name="price" placeholder="Цена в рублях" min="1" required>
                <button type="submit">Добавить в каталог</button>
            </form>
        </div>

        <div class="card">
            <h2>+ Оформить заказ</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_order">
                <select name="client_id" required>
                    <option value="">Выберите клиента...</option>
                    <?php foreach ($allClients as $c): ?>
                        <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="car-checkboxes">
                    <?php foreach ($allCars as $car): ?>
                        <label>
                            <input type="checkbox" name="car_ids[]" value="<?= $car['id'] ?>">
                            <?= htmlspecialchars($car['name']) ?> (<?= money($car['price']) ?>)
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit">Оформить покупку</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
