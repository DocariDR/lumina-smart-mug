<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

use Lumina\Settings\ProductSettings;

// Nom du produit : valeur effective (administration ou défaut de config).
$configFile = __DIR__ . '/../config/config.php';
$config = is_file($configFile) ? require $configFile : [];
$productName = ProductSettings::forPublicSite($config)['product']['name'];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex" />
    <meta name="theme-color" content="#a04000" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <title>Demonstration terms | Lumina Smart Mug</title>
    <link rel="stylesheet" href="assets/css/styles.css" />
    <link rel="stylesheet" href="assets/css/v3-overrides.css" />
</head>
<body>
    <main class="container legal-page">
        <section>
            <h1>Demonstration terms</h1>
            <p><strong>This website is a technical demonstration.</strong> It is not currently open for a real sale or a binding commercial preorder.</p>
            <h2>Product and price</h2>
            <p>The <?= htmlspecialchars($productName, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>, the USD price and the indicative XOF conversion are displayed to demonstrate the preorder journey. They do not constitute a commercial offer.</p>
            <h2>Sandbox payment</h2>
            <p>The payment button may redirect you to a FedaPay sandbox page. Any transaction made there is a test transaction. It is not a real purchase and does not create an obligation to deliver a product.</p>
            <h2>Delivery and refunds</h2>
            <p>No product is delivered from this demonstration. No commercial delivery date, withdrawal period, warranty commitment or refund policy is offered at this stage. These terms will be replaced before any real sale opens.</p>
            <h2>Information to be completed before launch</h2>
            <p>The operator identity, postal address, contact details, delivery area, delivery schedule, warranty, withdrawal terms and refund process will be added before commercial use.</p>
            <p><a href="legal.html">Legal notice</a> · <a href="privacy.html">Privacy policy</a> · <a href="order.php">Back to the form</a></p>
        </section>
    </main>
</body>
</html>