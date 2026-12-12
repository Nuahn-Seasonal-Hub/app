<?php
require_once "../config/init.php";
include "../includes/header.php";

$products = [];
try {
    $stmt = $pdo->query("SELECT p.*, c.name AS category_name 
                         FROM products p 
                         JOIN categories c ON p.category_id = c.id 
                         ORDER BY p.created_at DESC");
    $products = $stmt->fetchAll();
} catch (Throwable $e) {
    $products = [];
}
?>

<main class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-primary btn-sm" href="cart.php">' . nu_lucide('briefcase', 14) . ' View Cart</a>';
    nu_page_hero('Seasonal Store', 'Product <span>Catalog</span>', 'Essential seasonal gear, maintenance supplies, and add-ons curated for Canadian weather.', $heroActs);
  ?>

  <?php if (!$products): ?>
    <div class="nu-empty-card">
      <div class="nu-empty-box__ic"><?= nu_lucide('briefcase', 24) ?></div>
      <div style="font-weight:700">No products listed yet</div>
      <p style="font-size:13px;color:var(--muted);margin:0">Seasonal gear and add-ons will appear here soon.</p>
    </div>
  <?php else: ?>
    <div class="nu-grid-3">
      <?php foreach ($products as $product): ?>
        <article class="nu-bento nu-bento--lift" style="display:flex;flex-direction:column;gap:12px">
          <?php if (!empty($product['photo'])): ?>
            <img src="../uploads/<?= nu_e($product['photo']) ?>" alt="<?= nu_e($product['name']) ?>" style="width:100%;height:190px;object-fit:cover;border-radius:18px" loading="lazy">
          <?php endif; ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
            <span class="nu-pill nu-pill--muted"><?= nu_e($product['category_name']) ?></span>
            <span style="font-size:1rem;font-weight:800" class="nu-tabnums">$<?= number_format((float) $product['price'], 2) ?></span>
          </div>
          <h2 style="font-size:1.05rem;font-weight:700;margin:0"><?= nu_e($product['name']) ?></h2>
          <p style="font-size:13px;color:var(--muted);margin:0;flex:1"><?= nu_e($product['description']) ?></p>
          <a href="add_to_cart.php?id=<?= (int) $product['id'] ?>" class="btn btn-primary btn-block" style="margin-top:4px">Add to Cart <?= nu_lucide('arrow-right', 14) ?></a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<?php include "../includes/footer.php"; ?>
