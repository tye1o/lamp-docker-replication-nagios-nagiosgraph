<?php
require 'config.php';

$errors = [];
$messages = [];

// ------------------ ОБРОБКА POST (запис у MAIN) ------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        $pdoMain = get_main_pdo();

        if ($action === 'add_user') {
            $name  = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '' || $email === '') {
                $errors[] = 'Імʼя та email обовʼязкові.';
            } else {
                // створюємо юзера
                $stmt = $pdoMain->prepare(
                    "INSERT INTO users (name, email) VALUES (:name, :email)"
                );
                $stmt->execute([
                    ':name'  => $name,
                    ':email' => $email,
                ]);
                $userId = (int)$pdoMain->lastInsertId();

                // створюємо йому один рахунок (демо-варіант, один акаунт на юзера)
                $accountNumber = 'UA' . str_pad((string)$userId, 4, '0', STR_PAD_LEFT);
                $stmt = $pdoMain->prepare(
                    "INSERT INTO accounts (user_id, account_number, currency, balance)
                     VALUES (:user_id, :account_number, 'UAH', 0)"
                );
                $stmt->execute([
                    ':user_id'        => $userId,
                    ':account_number' => $accountNumber,
                ]);

                $messages[] = 'Користувача додано.';
            }

        } elseif ($action === 'add_merchant') {
            $name     = trim($_POST['name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $city     = trim($_POST['city'] ?? '');

            if ($name === '' || $category === '') {
                $errors[] = 'Назва магазину та категорія обовʼязкові.';
            } else {
                $stmt = $pdoMain->prepare(
                    "INSERT INTO merchants (name, category, city)
                     VALUES (:name, :category, :city)"
                );
                $stmt->execute([
                    ':name'     => $name,
                    ':category' => $category,
                    ':city'     => $city !== '' ? $city : null,
                ]);
                $messages[] = 'Магазин додано.';
            }

        } elseif ($action === 'add_transaction') {
            // Покупка в магазині (витрата з рахунку)
            $accountId   = (int)($_POST['account_id'] ?? 0);
            $merchantId  = (int)($_POST['merchant_id'] ?? 0);
            $rawAmount   = (float)($_POST['amount'] ?? 0);
            $description = trim($_POST['description'] ?? '');

            if ($accountId <= 0 || $rawAmount <= 0) {
                $errors[] = 'Потрібно вибрати рахунок та ввести суму > 0.';
            } else {
                // Для покупки зберігаємо суму зі знаком мінус (витрата)
                $amount = -abs($rawAmount);

                $pdoMain->beginTransaction();

                // Вставляємо транзакцію
                $stmt = $pdoMain->prepare(
                    "INSERT INTO transactions (account_id, merchant_id, amount, type, description)
                     VALUES (:account_id, :merchant_id, :amount, 'PAYMENT', :description)"
                );
                $stmt->execute([
                    ':account_id'  => $accountId,
                    ':merchant_id' => $merchantId ?: null,
                    ':amount'      => $amount,
                    ':description' => $description !== '' ? $description : null,
                ]);

                // Оновлюємо баланс рахунку
                $stmt = $pdoMain->prepare(
                    "UPDATE accounts SET balance = balance + :amount WHERE id = :account_id"
                );
                $stmt->execute([
                    ':amount'     => $amount,
                    ':account_id' => $accountId,
                ]);

                $pdoMain->commit();

                $messages[] = 'Покупку додано.';
            }

        } elseif ($action === 'add_deposit') {
            // Поповнення рахунку (DEPOSIT)
            $accountId   = (int)($_POST['account_id'] ?? 0);
            $rawAmount   = (float)($_POST['amount'] ?? 0);
            $description = trim($_POST['description'] ?? '');

            if ($accountId <= 0 || $rawAmount <= 0) {
                $errors[] = 'Потрібно вибрати рахунок та ввести суму > 0 для депозиту.';
            } else {
                // Для депозиту зберігаємо суму зі знаком плюс (надходження)
                $amount = abs($rawAmount);

                $pdoMain->beginTransaction();

                // Вставляємо транзакцію DEPOSIT без магазину
                $stmt = $pdoMain->prepare(
                    "INSERT INTO transactions (account_id, merchant_id, amount, type, description)
                     VALUES (:account_id, NULL, :amount, 'DEPOSIT', :description)"
                );
                $stmt->execute([
                    ':account_id'  => $accountId,
                    ':amount'      => $amount,
                    ':description' => $description !== '' ? $description : null,
                ]);

                // Оновлюємо баланс рахунку
                $stmt = $pdoMain->prepare(
                    "UPDATE accounts SET balance = balance + :amount WHERE id = :account_id"
                );
                $stmt->execute([
                    ':amount'     => $amount,
                    ':account_id' => $accountId,
                ]);

                $pdoMain->commit();

                $messages[] = 'Депозит додано.';
            }
        }

        // Після POST робимо redirect, щоб уникнути повторної відправки форми
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;

    } catch (Throwable $e) {
        if (isset($pdoMain) && $pdoMain instanceof PDO && $pdoMain->inTransaction()) {
            $pdoMain->rollBack();
        }
        $errors[] = 'Помилка при записі в основну БД: ' . $e->getMessage();
    }
}

// ------------------ ЧИТАННЯ ДАНИХ З REPLICA ------------------
try {
    $pdoReplica = get_replica_pdo();

    // 1) Юзери + сумарний баланс
    $sqlUsers = "
        SELECT u.id, u.name, u.email,
               IFNULL(SUM(a.balance), 0) AS total_balance
        FROM users u
        LEFT JOIN accounts a ON a.user_id = u.id
        GROUP BY u.id, u.name, u.email
        ORDER BY u.id
    ";
    $users = $pdoReplica->query($sqlUsers)->fetchAll();

    // 2) Рахунки
    $sqlAccounts = "
        SELECT a.id, a.user_id, a.account_number, a.balance
        FROM accounts a
        ORDER BY a.id
    ";
    $accounts = $pdoReplica->query($sqlAccounts)->fetchAll();

    // Зручно зібрати рахунки по user_id
    $accountsByUser = [];
    foreach ($accounts as $acc) {
        $accountsByUser[$acc['user_id']][] = $acc;
    }

    // 3) Магазини
    $sqlMerchants = "
        SELECT id, name, category, city
        FROM merchants
        ORDER BY name
    ";
    $merchants = $pdoReplica->query($sqlMerchants)->fetchAll();

    // 4) Останні транзакції (історія покупок + депозитів)
    $sqlTx = "
        SELECT t.id,
               t.created_at,
               t.amount,
               t.type,
               t.description,
               u.name  AS user_name,
               a.account_number,
               m.name  AS merchant_name
        FROM transactions t
        JOIN accounts a   ON t.account_id = a.id
        JOIN users   u    ON a.user_id  = u.id
        LEFT JOIN merchants m ON t.merchant_id = m.id
        ORDER BY t.created_at DESC
        LIMIT 50
    ";
    $transactions = $pdoReplica->query($sqlTx)->fetchAll();

} catch (Throwable $e) {
    $errors[] = 'Не вдалося прочитати дані з репліки: ' . $e->getMessage();
    $users = $accounts = $merchants = $transactions = [];
    $accountsByUser = [];
}

?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <title>Demo Bank App (Replica)</title>
    <style>
        body { font-family: sans-serif; margin: 20px; }
        h2 { margin-top: 40px; }
        table { border-collapse: collapse; margin-top: 10px; width: 100%; }
        th, td { border: 1px solid #ccc; padding: 4px 8px; text-align: left; }
        th { background: #f0f0f0; }
        .flex { display: flex; gap: 40px; align-items: flex-start; }
        .box { border: 1px solid #ddd; padding: 10px; border-radius: 4px; }
        .messages { color: green; }
        .errors { color: red; }
        form.inline { display: inline-block; }
        .amount-payment { color: #b00000; }
        .amount-deposit { color: #006600; }
    </style>
</head>
<body>
    <h1>Demo Bank App (запис у main, читання з replica)</h1>

    <?php if ($messages): ?>
        <div class="messages">
            <?php foreach ($messages as $msg): ?>
                <div><?= htmlspecialchars($msg) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="errors">
            <?php foreach ($errors as $err): ?>
                <div><?= htmlspecialchars($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- =================== КОРИСТУВАЧІ + БАЛАНСИ =================== -->
    <h2>Користувачі банку та їхні баланси</h2>
    <table>
        <tr>
            <th>ID</th>
            <th>Імʼя</th>
            <th>Email</th>
            <th>Рахунки та поточний баланс</th>
            <th>Сумарний баланс</th>
        </tr>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['id']) ?></td>
                <td><?= htmlspecialchars($u['name']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td>
                    <?php
                        $userAccounts = $accountsByUser[$u['id']] ?? [];
                        if (!$userAccounts) {
                            echo '<em>Немає рахунків</em>';
                        } else {
                            foreach ($userAccounts as $acc):
                    ?>
                        <div>
                            Рахунок <?= htmlspecialchars($acc['account_number']) ?>:
                            <strong><?= htmlspecialchars(number_format((float)$acc['balance'], 2, '.', '')) ?></strong>
                        </div>
                    <?php
                            endforeach;
                        }
                    ?>
                </td>
                <td><?= htmlspecialchars(number_format((float)$u['total_balance'], 2, '.', '')) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <!-- Форма додавання користувача -->
    <h3>Додати нового користувача</h3>
    <form method="post" action="">
        <input type="hidden" name="action" value="add_user">
        <label>
            Імʼя:
            <input type="text" name="name" required>
        </label>
        <label>
            Email:
            <input type="email" name="email" required>
        </label>
        <button type="submit">Додати</button>
    </form>

    <!-- =================== МАГАЗИНИ =================== -->
    <h2>Магазини</h2>
    <div class="flex">
        <div class="box" style="flex:2;">
            <table>
                <tr>
                    <th>ID</th>
                    <th>Назва</th>
                    <th>Категорія (тип/цінова група)</th>
                    <th>Місто</th>
                </tr>
                <?php foreach ($merchants as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['id']) ?></td>
                        <td><?= htmlspecialchars($m['name']) ?></td>
                        <td><?= htmlspecialchars($m['category']) ?></td>
                        <td><?= htmlspecialchars($m['city'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="box" style="flex:1;">
            <h3>Додати магазин</h3>
            <form method="post" action="">
                <input type="hidden" name="action" value="add_merchant">
                <div>
                    <label>
                        Назва:<br>
                        <input type="text" name="name" required>
                    </label>
                </div>
                <div>
                    <label>
                        Категорія (наприклад, Groceries, Electronics, Food):<br>
                        <input type="text" name="category" required>
                    </label>
                </div>
                <div>
                    <label>
                        Місто:<br>
                        <input type="text" name="city">
                    </label>
                </div>
                <button type="submit">Додати магазин</button>
            </form>
        </div>
    </div>

    <!-- =================== ДОДАТИ ПОКУПКУ =================== -->
    <h2>Додати покупку</h2>
    <form method="post" action="">
        <input type="hidden" name="action" value="add_transaction">

        <label>
            Рахунок користувача:
            <select name="account_id" required>
                <option value="">-- виберіть --</option>
                <?php foreach ($accounts as $acc): ?>
                    <?php
                    $userName = '';
                    foreach ($users as $u) {
                        if ($u['id'] == $acc['user_id']) {
                            $userName = $u['name'];
                            break;
                        }
                    }
                    ?>
                    <option value="<?= htmlspecialchars($acc['id']) ?>">
                        <?= htmlspecialchars($userName) ?> (<?= htmlspecialchars($acc['account_number']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Магазин:
            <select name="merchant_id">
                <option value="0">-- без магазину --</option>
                <?php foreach ($merchants as $m): ?>
                    <option value="<?= htmlspecialchars($m['id']) ?>">
                        <?= htmlspecialchars($m['name']) ?> (<?= htmlspecialchars($m['city'] ?? '') ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Сума покупки (позитивне число):
            <input type="number" step="0.01" name="amount" required>
        </label>

        <label>
            Опис:
            <input type="text" name="description" placeholder="Наприклад, 'продукти', 'обід'">
        </label>

        <button type="submit">Зберегти покупку</button>
    </form>

    <!-- =================== ДОДАТИ ДЕПОЗИТ =================== -->
    <h2>Поповнити рахунок (DEPOSIT)</h2>
    <form method="post" action="">
        <input type="hidden" name="action" value="add_deposit">

        <label>
            Рахунок користувача:
            <select name="account_id" required>
                <option value="">-- виберіть --</option>
                <?php foreach ($accounts as $acc): ?>
                    <?php
                    $userName = '';
                    foreach ($users as $u) {
                        if ($u['id'] == $acc['user_id']) {
                            $userName = $u['name'];
                            break;
                        }
                    }
                    ?>
                    <option value="<?= htmlspecialchars($acc['id']) ?>">
                        <?= htmlspecialchars($userName) ?> (<?= htmlspecialchars($acc['account_number']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Сума поповнення (позитивне число):
            <input type="number" step="0.01" name="amount" required>
        </label>

        <label>
            Опис:
            <input type="text" name="description" placeholder="Наприклад, 'зарплата', 'переказ від батьків'">
        </label>

        <button type="submit">Зберегти депозит</button>
    </form>

    <!-- =================== ІСТОРІЯ ТРАНЗАКЦІЙ =================== -->
    <h2>Історія транзакцій (останні 50)</h2>
    <table>
        <tr>
            <th>ID</th>
            <th>Час</th>
            <th>Тип</th>
            <th>Користувач</th>
            <th>Рахунок</th>
            <th>Магазин</th>
            <th>Сума</th>
            <th>Опис</th>
        </tr>
        <?php foreach ($transactions as $t): ?>
            <?php
                $amountClass = $t['type'] === 'DEPOSIT' ? 'amount-deposit' : 'amount-payment';
            ?>
            <tr>
                <td><?= htmlspecialchars($t['id']) ?></td>
                <td><?= htmlspecialchars($t['created_at']) ?></td>
                <td><?= htmlspecialchars($t['type']) ?></td>
                <td><?= htmlspecialchars($t['user_name']) ?></td>
                <td><?= htmlspecialchars($t['account_number']) ?></td>
                <td><?= htmlspecialchars($t['merchant_name'] ?? '-') ?></td>
                <td class="<?= $amountClass ?>">
                    <?= htmlspecialchars(number_format((float)$t['amount'], 2, '.', '')) ?>
                </td>
                <td><?= htmlspecialchars($t['description'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <p><small>
        Нагадування: запис іде в <strong>mysql-main</strong>, а читання в цій сторінці — з <strong>mysql-replica</strong>.
        Якщо реплікація трохи відстає, зміни можуть зʼявлятися з затримкою — і це якраз видно на твоїх графіках.
    </small></p>
</body>
</html>
