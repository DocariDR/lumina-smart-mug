<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

use Lumina\Settings\ProductSettings;

// Prix et nom affichés : valeurs effectives (administration ou défauts de config).
$configFile = __DIR__ . '/../config/config.php';
$config = is_file($configFile) ? require $configFile : [];
$product = ProductSettings::forPublicSite($config)['product'];
$priceLabel = ProductSettings::formatCents((int) $product['unit_price_cents']);
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Lumina Smart Mug | Perfect temperature, every time</title>
    <meta name="description" content="Lumina Smart Mug keeps your coffee at your preferred temperature for up to 8 hours. Sign up for news about the Lumina Smart Mug." />
    <meta name="theme-color" content="#a04000" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <meta property="og:type" content="website" />
    <meta property="og:title" content="Lumina Smart Mug" />
    <meta property="og:description" content="The perfect temperature, every time." />
    <meta name="twitter:card" content="summary" />
    <link rel="stylesheet" href="assets/css/styles.css" />
    <link rel="stylesheet" href="assets/css/v3-overrides.css" />
    <script src="assets/js/form.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#hero">Skip to content</a>
    <header id="header">
        <div class="wrapper">
            <div class="logo-container">
                <a class="nav-link" href="#hero"><span class="logo-text">Lumina</span></a>
            </div>
            <nav id="nav-bar" aria-label="Main">
                <a class="nav-link" href="#features">Features</a>
                <a class="nav-link" href="#how-it-works">How It Works</a>
                <a class="nav-link" href="#pricing">Pricing</a>
            </nav>
        </div>
    </header>
    <main class="container">
        <section id="hero">
            <h1>The perfect temperature, every time.</h1>
            <p>Sign up for our newsletter to get notified when we launch!</p>
            <form id="form" method="post" action="subscribe.php">
                <label for="email" class="sr-only">Email address</label>
                <input id="email" type="email" name="email" placeholder="Enter your email address" autocomplete="email" required/>
                <div class="hp" aria-hidden="true">
                    <label for="website">Leave this field empty</label>
                    <input id="website" type="text" name="website" tabindex="-1" autocomplete="off" />
                </div>
                <label class="consent">
                    <input type="checkbox" name="consent" value="1" required />
                    <span>I agree to receive the Lumina newsletter by email. I can unsubscribe at any time. Read the <a href="privacy.html" target="_blank" rel="noopener">privacy policy</a>.</span>
                </label>
                <input id="submit" type="submit" value="Subscribe" />
            </form>
            <p id="form-message" class="form-message" role="status" aria-live="polite"></p>
        </section>
        <section id="features">
            <h2>Features</h2>
            <div class="feature-grid">
                <div class="feature">
                    <h3>All-Day Battery</h3>
                    <p>Keep your coffee hot for up to 8 hours on a single charge.</p>
                </div>
                <div class="feature">
                    <h3>App Controlled</h3>
                    <p>Set your exact preferred drinking temperature directly from your smartphone.</p>
                </div>
                <div class="feature">
                    <h3>Auto Sleep</h3>
                    <p>Intelligently turns on when liquid is poured in, and sleeps when empty.</p>
                </div>
            </div>
        </section>
        <section id="how-it-works">
            <h2>How It Works</h2>
            <div class="video-container">
                <iframe id="video" src="https://www.youtube-nocookie.com/embed/tgbNymZ7vqY" title="Product Demonstration" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen>
                </iframe>
            </div>
        </section>
        <section id="pricing">
            <h2>Pricing</h2>
            <div class="pricing-card">
                <h3><?= htmlspecialchars($product['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></h3>
                <p class="price">$<?= $priceLabel ?></p>
                <p>Product demonstration with a displayed price of $<?= $priceLabel ?>.</p>
                <a class="buy-btn" href="order.php">Continue to the payment demo</a>
                <p class="note">No real sale or delivery is currently offered. The button opens a FedaPay sandbox payment flow.</p>
            </div>
        </section>
    </main>
    <footer class="site-footer">
        <p><a href="legal.html">Legal notice</a>  <a href="terms.php">Demonstration terms</a>  <a href="privacy.html">Privacy policy</a></p>
    </footer>
</body>
</html>