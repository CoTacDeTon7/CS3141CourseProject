<?php
session_start();
require_once __DIR__ . '/db.php';

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function postValue(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'employee') {
    header('Location: ./login.php');
    exit();
}

if (!empty($_SESSION['password_reset'])) {
    header('Location: ./login.php?action=change_password');
    exit();
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$dbh = connectDB();
$message = $_SESSION['employee_message'] ?? null;
unset($_SESSION['employee_message']);

$selectedProductId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$selectedProductId = ($selectedProductId !== false && $selectedProductId !== null)
    ? $selectedProductId
    : 0;
$view = $_GET['view'] ?? 'stock';
if (!is_string($view) || !in_array($view, ['stock', 'price'], true)) {
    $view = 'stock';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = postValue('csrf_token');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = ['error', 'Session expired. Please try again.'];
    } elseif (isset($_POST['logout'])) {
        session_unset();
        session_destroy();
        header('Location: ./cust_main.php');
        exit();
    } elseif (isset($_POST['restock']) || isset($_POST['change_price'])) {
        $productId = filter_var(postValue('product_id'), FILTER_VALIDATE_INT);
        $action = isset($_POST['restock']) ? 'restock' : 'change_price';
        $value = postValue($action === 'restock' ? 'new_stock' : 'new_price');

        if ($productId === false || $productId < 1) {
            $message = ['error', 'Choose a valid product.'];
        } elseif ($action === 'restock'
            && (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 0)
        ) {
            $message = ['error', 'Enter a stock quantity of zero or more.'];
        } elseif ($action === 'change_price'
            && (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value) || (float)$value <= 0)
        ) {
            $message = ['error', 'Enter a valid price greater than zero, with up to two decimals.'];
        } else {
            try {
                $dbh->beginTransaction();
                $statement = $dbh->prepare(
                    'SELECT product_name, current_stock, current_price
                     FROM product
                     WHERE product_id = :product_id
                     FOR UPDATE'
                );
                $statement->execute(['product_id' => $productId]);
                $product = $statement->fetch();

                if (!$product) {
                    $dbh->rollBack();
                    $message = ['error', 'That product could not be found.'];
                } else {
                    $oldStock = (int)$product['current_stock'];
                    $oldPrice = (string)$product['current_price'];
                    $newStock = $action === 'restock' ? (int)$value : $oldStock;
                    $newPrice = $action === 'change_price'
                        ? number_format((float)$value, 2, '.', '')
                        : $oldPrice;
                    $hasChanged = $action === 'restock'
                        ? $newStock !== $oldStock
                        : (float)$newPrice !== (float)$oldPrice;

                    if (!$hasChanged) {
                        $dbh->rollBack();
                        $message = ['error', 'The product already has that value.'];
                    } else {
                        $statement = $dbh->prepare(
                            'SELECT COALESCE(MAX(seq_no), 0) + 1
                             FROM product_history
                             WHERE product_id = :product_id'
                        );
                        $statement->execute(['product_id' => $productId]);
                        $nextSequence = (int)$statement->fetchColumn();

                        if ($action === 'restock') {
                            $statement = $dbh->prepare(
                                'UPDATE product SET current_stock = :new_stock
                                 WHERE product_id = :product_id'
                            );
                            $statement->execute([
                                'new_stock' => $newStock,
                                'product_id' => $productId,
                            ]);
                        } else {
                            $statement = $dbh->prepare(
                                'UPDATE product SET current_price = :new_price
                                 WHERE product_id = :product_id'
                            );
                            $statement->execute([
                                'new_price' => $newPrice,
                                'product_id' => $productId,
                            ]);
                        }

                        $statement = $dbh->prepare(
                            'INSERT INTO product_history
                                (product_id, seq_no, action, old_price, new_price,
                                 old_stock, new_stock, emp_id)
                             VALUES
                                (:product_id, :seq_no, \'UPDATE\', :old_price,
                                 :new_price, :old_stock, :new_stock, :emp_id)'
                        );
                        $statement->execute([
                            'product_id' => $productId,
                            'seq_no' => $nextSequence,
                            'old_price' => $action === 'change_price' ? $oldPrice : null,
                            'new_price' => $action === 'change_price' ? $newPrice : null,
                            'old_stock' => $action === 'restock' ? $oldStock : null,
                            'new_stock' => $action === 'restock' ? $newStock : null,
                            'emp_id' => (int)$_SESSION['user_id'],
                        ]);
                        $dbh->commit();

                        $label = $action === 'restock'
                            ? 'Stock quantity updated.'
                            : 'Product price updated.';
                        $_SESSION['employee_message'] = ['ok', $label];
                        header(
                            'Location: ./emp_main.php?view='
                                . ($action === 'restock' ? 'stock' : 'price')
                                . '&product_id=' . $productId
                        );
                        exit();
                    }
                }
            } catch (PDOException $exception) {
                if ($dbh->inTransaction()) {
                    $dbh->rollBack();
                }
                error_log('Employee product update failed: ' . $exception->getMessage());
                $message = ['error', 'The product could not be updated. Please try again.'];
            }
        }

        if ($productId !== false && $productId > 0) {
            $selectedProductId = $productId;
        }
    }
}

$products = $dbh->query(
    'SELECT product_id, product_name, current_price, current_stock, is_discontinued
     FROM product
     ORDER BY product_name'
)->fetchAll();

$selectedProduct = null;
foreach ($products as $product) {
    if ((int)$product['product_id'] === $selectedProductId) {
        $selectedProduct = $product;
        break;
    }
}
if ($selectedProduct === null && $products) {
    $selectedProduct = $products[0];
    $selectedProductId = (int)$selectedProduct['product_id'];
}

$history = [];
if ($selectedProduct !== null) {
    if ($view === 'stock') {
        $statement = $dbh->prepare(
            'SELECT ph.change_time, ph.old_stock, ph.new_stock,
                    e.username AS employee_username,
                    c.username AS customer_username, ph.order_id
             FROM product_history ph
             LEFT JOIN employee e ON ph.emp_id = e.employee_id
             LEFT JOIN customers c ON ph.cust_id = c.customer_id
             WHERE ph.product_id = :product_id
               AND (ph.old_stock IS NOT NULL OR ph.new_stock IS NOT NULL)
             ORDER BY ph.change_time DESC, ph.seq_no DESC'
        );
    } else {
        $statement = $dbh->prepare(
            'SELECT ph.change_time, ph.old_price, ph.new_price,
                    e.username AS employee_username
             FROM product_history ph
             LEFT JOIN employee e ON ph.emp_id = e.employee_id
             WHERE ph.product_id = :product_id
               AND (ph.old_price IS NOT NULL OR ph.new_price IS NOT NULL)
             ORDER BY ph.change_time DESC, ph.seq_no DESC'
        );
    }
    $statement->execute(['product_id' => $selectedProductId]);
    $history = $statement->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee | Husky Store</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <a class="brand" href="emp_main.php">Husky Store</a>
    <nav>
        <a href="emp_main.php">Employee home</a>
        <a href="login.php?action=change_password">Change password</a>
        <form class="inline" method="post" action="emp_main.php">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <button class="small" type="submit" name="logout">Logout</button>
        </form>
    </nav>
</header>
<main>
    <h1>Employee dashboard</h1>
    <p class="welcome">Welcome, <?= h($_SESSION['username'] ?? 'Employee') ?>.</p>
    <?php if ($message): ?>
        <p class="msg <?= h($message[0]) ?>"><?= h($message[1]) ?></p>
    <?php endif; ?>

    <h2>Products</h2>
    <?php if (!$products): ?>
        <p class="hint">There are no products to manage.</p>
    <?php else: ?>
        <table>
            <tr>
                <th>Product</th>
                <th class="num">Current stock</th>
                <th class="num">Current price</th>
                <th>Status</th>
            </tr>
            <?php foreach ($products as $product): ?>
                <tr>
                    <td><?= h($product['product_name']) ?></td>
                    <td class="num"><?= (int)$product['current_stock'] ?></td>
                    <td class="num">$<?= number_format((float)$product['current_price'], 2) ?></td>
                    <td><?= $product['is_discontinued'] ? 'Discontinued' : 'Active' ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <div class="cols">
            <form class="box" method="post" action="emp_main.php?view=stock">
                <h2>Restock product</h2>
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <label>Product
                    <select name="product_id" required>
                        <?php foreach ($products as $product): ?>
                            <option
                                value="<?= (int)$product['product_id'] ?>"
                                <?= (int)$product['product_id'] === $selectedProductId ? 'selected' : '' ?>>
                                <?= h($product['product_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>New stock quantity
                    <input type="number" name="new_stock" min="0" step="1" required>
                </label>
                <button type="submit" name="restock">Save stock quantity</button>
            </form>

            <form class="box" method="post" action="emp_main.php?view=price">
                <h2>Change product price</h2>
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <label>Product
                    <select name="product_id" required>
                        <?php foreach ($products as $product): ?>
                            <option
                                value="<?= (int)$product['product_id'] ?>"
                                <?= (int)$product['product_id'] === $selectedProductId ? 'selected' : '' ?>>
                                <?= h($product['product_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>New price
                    <input type="number" name="new_price" min="0.01" step="0.01" required>
                </label>
                <button type="submit" name="change_price">Save price</button>
            </form>
        </div>

        <h2>Product history</h2>
        <form class="inline" method="get" action="emp_main.php">
            <label for="history_product">Product</label>
            <select id="history_product" name="product_id" required>
                <?php foreach ($products as $product): ?>
                    <option
                        value="<?= (int)$product['product_id'] ?>"
                        <?= (int)$product['product_id'] === $selectedProductId ? 'selected' : '' ?>>
                        <?= h($product['product_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="view" value="stock">Stock history</button>
            <button class="secondary" type="submit" name="view" value="price">Price history</button>
        </form>

        <h3>
            <?= $view === 'stock' ? 'Stock history' : 'Price history' ?>
            &mdash; <?= h($selectedProduct['product_name']) ?>
        </h3>
        <?php if (!$history): ?>
            <p class="hint">
                No <?= $view === 'stock' ? 'stock' : 'price' ?> changes have been recorded
                for this product.
            </p>
        <?php elseif ($view === 'stock'): ?>
            <table>
                <tr>
                    <th>Time</th>
                    <th class="num">Old stock</th>
                    <th class="num">New stock</th>
                    <th>Changed by</th>
                    <th>Order</th>
                </tr>
                <?php foreach ($history as $entry): ?>
                    <?php
                    $actor = $entry['employee_username']
                        ? 'Employee: ' . $entry['employee_username']
                        : ($entry['customer_username'] ? 'Customer: ' . $entry['customer_username'] : 'System');
                    ?>
                    <tr>
                        <td><?= h($entry['change_time']) ?></td>
                        <td class="num">
                            <?= $entry['old_stock'] === null ? '&mdash;' : (int)$entry['old_stock'] ?>
                        </td>
                        <td class="num">
                            <?= $entry['new_stock'] === null ? '&mdash;' : (int)$entry['new_stock'] ?>
                        </td>
                        <td><?= h($actor) ?></td>
                        <td>
                            <?= $entry['order_id'] === null ? '&mdash;' : '#' . (int)$entry['order_id'] ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php else: ?>
            <table>
                <tr>
                    <th>Time</th>
                    <th class="num">Old price</th>
                    <th class="num">New price</th>
                    <th class="num">Change</th>
                    <th>Changed by</th>
                </tr>
                <?php foreach ($history as $entry): ?>
                    <?php
                    $oldPrice = (float)$entry['old_price'];
                    $newPrice = (float)$entry['new_price'];
                    $percentChange = $oldPrice > 0
                        ? (($newPrice - $oldPrice) / $oldPrice) * 100
                        : null;
                    ?>
                    <tr>
                        <td><?= h($entry['change_time']) ?></td>
                        <td class="num">
                            <?= $entry['old_price'] === null ? '&mdash;' : '$' . number_format($oldPrice, 2) ?>
                        </td>
                        <td class="num">
                            <?= $entry['new_price'] === null ? '&mdash;' : '$' . number_format($newPrice, 2) ?>
                        </td>
                        <td class="num">
                            <?= $percentChange === null ? '&mdash;' : number_format($percentChange, 2) . '%' ?>
                        </td>
                        <td>
                            <?= $entry['employee_username'] ? 'Employee: ' . h($entry['employee_username']) : 'System' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
