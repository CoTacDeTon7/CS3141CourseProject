<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'employee') {
    header('Location: emp_main.php');
    exit();
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$dbh = connectDB();
$isLoggedIn = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer';
$cid = $isLoggedIn ? (int)$_SESSION['user_id'] : null;
$view = $_GET['view'] ?? 'shop';
$catId = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : null;

if (in_array($view, ['cart', 'orders']) && !$isLoggedIn) {
    header('Location: ./login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isLoggedIn) {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION['msg'] = ['error', 'Session expired. Please try again.'];
        header('Location: cust_main.php');
        exit();
    }
    $act = $_POST['action'] ?? '';
    $pid = (int)($_POST['product_id'] ?? 0);

    if ($act === 'add') {
        $qty = max(1, (int)($_POST['quantity'] ?? 1));
        $stmt = $dbh->prepare(
            "INSERT INTO shopping_carts (customer_id, product_id, quantity)
             VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
        );
        $stmt->execute([$cid, $pid, $qty]);
        $_SESSION['msg'] = ['ok', 'Added to cart.'];
        header('Location: cust_main.php' . ($catId ? "?category_id=$catId" : ''));
        exit();
    }

    if ($act === 'update') {
        $qty = (int)($_POST['quantity'] ?? 0);
        if ($qty <= 0) {
            $dbh->prepare("DELETE FROM shopping_carts WHERE customer_id = ? AND product_id = ?")->execute([$cid, $pid]);
        } else {
            $dbh->prepare("UPDATE shopping_carts SET quantity = ? WHERE customer_id = ? AND product_id = ?")->execute([$qty, $cid, $pid]);
        }
        $_SESSION['msg'] = ['ok', 'Cart updated.'];
        header('Location: cust_main.php?view=cart');
        exit();
    }

    if ($act === 'remove') {
        $dbh->prepare("DELETE FROM shopping_carts WHERE customer_id = ? AND product_id = ?")->execute([$cid, $pid]);
        $_SESSION['msg'] = ['ok', 'Item removed.'];
        header('Location: cust_main.php?view=cart');
        exit();
    }

    if ($act === 'checkout') {
        $stmt = $dbh->prepare("SELECT COUNT(*) FROM shopping_carts WHERE customer_id = ?");
        $stmt->execute([$cid]);
        if ($stmt->fetchColumn() > 0) {
            $call = $dbh->prepare("CALL checkout(?, @order_id, @out_of_stock)");
            $call->execute([$cid]);
            $call->closeCursor();
            $out = $dbh->query("SELECT @order_id AS oid, @out_of_stock AS bad_pid")->fetch();

            if ($out['oid']) {
                $_SESSION['msg'] = ['ok', "Thank you! Your order number is {$out['oid']}."];
                header('Location: cust_main.php?view=orders');
                exit();
            }
            $p = $dbh->prepare("SELECT product_name, current_stock, is_discontinued FROM product WHERE product_id = ?");
            $p->execute([$out['bad_pid']]);
            $bad = $p->fetch();
            $info = $bad['is_discontinued'] ? 'discontinued' : "only {$bad['current_stock']} left";
            $_SESSION['msg'] = ['error', "Cannot checkout {$bad['product_name']} ($info). Please update or remove it."];
        }
        header('Location: cust_main.php?view=cart');
        exit();
    }
}

$msg = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);

$cartCount = 0;
if ($isLoggedIn) {
    $st = $dbh->prepare("SELECT COALESCE(SUM(quantity), 0) FROM shopping_carts WHERE customer_id = ?");
    $st->execute([$cid]);
    $cartCount = (int)$st->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Husky Store</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <a class="brand" href="cust_main.php">Husky Store</a>
    <nav>
        <a href="cust_main.php">Shop</a>
        <?php if ($isLoggedIn): ?>
            <a href="cust_main.php?view=cart">Cart (<?= $cartCount ?>)</a>
            <a href="cust_main.php?view=orders">My orders</a>
            <a href="./login.php?action=change_password">Change password</a>
            <form class="inline" method="post" action="./login.php">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <button class="small" type="submit" name="logout">Logout</button>
            </form>
        <?php else: ?>
            <a href="./login.php">Login</a>
            <a href="./login.php?action=register">Register</a>
        <?php endif; ?>
    </nav>
</header>
<main>
    <?php if ($isLoggedIn): ?>
        <p class="welcome">Welcome, <?= h($_SESSION['username'] ?? 'Customer') ?>!</p>
    <?php endif; ?>
    <?php if ($msg): ?>
        <p class="msg <?= $msg[0] ?>"><?= h($msg[1]) ?></p>
    <?php endif; ?>

    <?php if ($view === 'cart'): ?>
        <h1>Your shopping cart</h1>
        <?php
        $st = $dbh->prepare(
            "SELECT sc.product_id, sc.quantity, p.product_name, p.current_price
             FROM shopping_carts sc JOIN product p ON sc.product_id = p.product_id
             WHERE sc.customer_id = ?"
        );
        $st->execute([$cid]);
        $items = $st->fetchAll();
        $total = 0;
        ?>
        <?php if (!$items): ?>
            <p class="hint">Your cart is empty.</p>
        <?php else: ?>
            <table>
                <tr><th>Product</th><th class="num">Price</th><th>Quantity</th><th class="num">Subtotal</th><th></th></tr>
                <?php foreach ($items as $it): $sub = $it['current_price'] * $it['quantity']; $total += $sub; ?>
                    <tr>
                        <td><?= h($it['product_name']) ?></td>
                        <td class="num">$<?= number_format($it['current_price'], 2) ?></td>
                        <td>
                            <form class="inline" method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= $it['product_id'] ?>">
                                <input type="number" name="quantity" value="<?= $it['quantity'] ?>" min="1" required>
                                <button class="small" type="submit">Update</button>
                            </form>
                        </td>
                        <td class="num">$<?= number_format($sub, 2) ?></td>
                        <td>
                            <form class="inline" method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= $it['product_id'] ?>">
                                <button class="secondary small" type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total"><td colspan="3">Total</td><td class="num">$<?= number_format($total, 2) ?></td><td></td></tr>
            </table>
            <form class="inline" method="post">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="checkout">
                <button type="submit">Check out</button>
                <a class="button secondary" href="cust_main.php">Continue shopping</a>
            </form>
        <?php endif; ?>

    <?php elseif ($view === 'orders'): ?>
        <h1>My orders</h1>
        <?php
        $st = $dbh->prepare("SELECT * FROM orders WHERE customer_id = ? ORDER BY order_date DESC, order_id DESC");
        $st->execute([$cid]);
        $orders = $st->fetchAll();
        $stItems = $dbh->prepare(
            "SELECT oi.product_id, p.product_name, oi.price, oi.quantity
             FROM order_items oi JOIN product p ON oi.product_id = p.product_id
             WHERE oi.order_id = ? ORDER BY oi.item_seq"
        );
        ?>
        <?php foreach ($orders as $o): $stItems->execute([$o['order_id']]); ?>
            <details class="order" open>
                <summary>Order #<?= $o['order_id'] ?> · <?= h($o['order_date']) ?> · <?= h($o['order_status']) ?> · $<?= number_format($o['total_dollars'], 2) ?></summary>
                <table>
                    <tr><th>Product ID</th><th>Product</th><th class="num">Price</th><th class="num">Qty</th></tr>
                    <?php foreach ($stItems->fetchAll() as $it): ?>
                        <tr>
                            <td><?= $it['product_id'] ?></td>
                            <td><?= h($it['product_name']) ?></td>
                            <td class="num">$<?= number_format($it['price'], 2) ?></td>
                            <td class="num"><?= $it['quantity'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </details>
        <?php endforeach; ?>

    <?php else: ?>
        <h1>Shop by category</h1>
        <?php $cats = $dbh->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetchAll(); ?>
        <form class="inline" method="get">
            <select name="category_id">
                <option value="">-- choose a category --</option>
                <?php foreach ($cats as $c): ?>
                    <option value="<?= $c['category_id'] ?>" <?= $catId === (int)$c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Show products</button>
        </form>
        <?php if (!$isLoggedIn): ?><p class="hint"><a href="./login.php">Log in</a> to add products to your cart.</p><?php endif; ?>
        <?php if ($catId !== null): ?>
            <?php
            $st = $dbh->prepare("SELECT product_id, product_name, current_price, current_stock FROM product WHERE category_id = ? AND is_discontinued = 0");
            $st->execute([$catId]);
            ?>
            <table>
                <tr><th>Product</th><th class="num">Price</th><th class="num">In stock</th><?php if ($isLoggedIn): ?><th>Add</th><?php endif; ?></tr>
                <?php foreach ($st->fetchAll() as $p): ?>
                    <tr>
                        <td><?= h($p['product_name']) ?></td>
                        <td class="num">$<?= number_format($p['current_price'], 2) ?></td>
                        <td class="num"><?= $p['current_stock'] ?></td>
                        <?php if ($isLoggedIn): ?>
                            <td>
                                <form class="inline" method="post" action="cust_main.php?category_id=<?= $catId ?>">
                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product_id" value="<?= $p['product_id'] ?>">
                                    <input type="number" name="quantity" value="1" min="1" required>
                                    <button class="small" type="submit">Add to cart</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
