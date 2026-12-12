<?php
require_once "../config/init.php";
if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/login.php"));
    exit;
}
include "../includes/header.php";

$user_id = (int) $_SESSION['user_id'];
$cart_items = [];
$grand_total = 0.0;
try {
    $stmt = $pdo->prepare("SELECT c.*, p.name, p.price 
                           FROM cart c 
                           JOIN products p ON c.product_id = p.id 
                           WHERE c.user_id = ?");
    $stmt->execute([$user_id]);
    $cart_items = $stmt->fetchAll();
    foreach ($cart_items as $it) {
        $grand_total += ((float) $it['price']) * ((int) $it['quantity']);
    }
} catch (Throwable $e) {
    $cart_items = [];
}
?>

<main class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-soft btn-sm" href="products.php">' . nu_lucide('chevron-left', 14) . ' Continue Shopping</a>';
    nu_page_hero('Checkout', 'Your <span>Cart</span>', 'Review your selected seasonal products before checkout.', $heroActs);
  ?>

  <?php if (!$cart_items): ?>
    <div class="nu-empty-card">
      <div class="nu-empty-box__ic"><?= nu_lucide('briefcase', 24) ?></div>
      <div style="font-weight:700">Your cart is empty</div>
      <p style="font-size:13px;color:var(--muted);margin:0">Browse our seasonal catalog to add items to your cart.</p>
      <a class="btn btn-primary btn-sm" href="products.php">Browse Catalog <?= nu_lucide('arrow-right', 14) ?></a>
    </div>
  <?php else: ?>
    <div class="nu-table-card" style="margin-bottom:20px">
      <table class="nu-table">
        <thead>
          <tr>
            <th>Product</th>
            <th style="text-align:right">Quantity</th>
            <th style="text-align:right">Price</th>
            <th style="text-align:right">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cart_items as $item): ?>
            <tr>
              <td style="font-weight:600"><?= nu_e($item['name']) ?></td>
              <td style="text-align:right"><?= (int) $item['quantity'] ?></td>
              <td style="text-align:right">$<?= number_format((float) $item['price'], 2) ?></td>
              <td style="text-align:right;font-weight:700">$<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="nu-bento nu-bento--grad" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px">
      <div>
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.1em;opacity:.8;font-weight:600">Order Total</div>
        <div style="font-size:1.65rem;font-weight:800" class="nu-tabnums">$<?= number_format($grand_total, 2) ?> CAD</div>
      </div>
      <a href="checkout.php" class="btn" style="background:#fff;color:#14171F;border-radius:999px;padding:12px 24px;font-weight:700">Proceed to Checkout <?= nu_lucide('arrow-right', 14) ?></a>
    </div>
  <?php endif; ?>
</main>

<?php include "../includes/footer.php"; ?>
