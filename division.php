<?php
require_once __DIR__ . '/includes/bootstrap.php';

$slug = strtolower((string)($_GET['slug'] ?? ''));
$slug = preg_replace('/[^a-z0-9-]/', '', $slug) ?? '';

$catalog = [
    'electronics' => [
        'order' => 1,
        'name' => 'JCC.LK',
        'tag' => 'Buy • Sell • Repair',
        'text' => 'Jayathissa Ceylon Company — your trusted destination for electronics, offering quality products, reliable repairs and professional technical services.',
        'points' => ['Buying and selling new and used electronics', 'Mobile phones, computers and electronic accessories', 'Professional electronic repairs and maintenance', 'Certified technicians and genuine replacement parts', 'Technical support and after-sales service'],
    ],
    'super' => [
        'order' => 2,
        'name' => 'Jayathissa Lanka Super',
        'tag' => 'Wholesale & Retail',
        'text' => 'Your convenient destination for fresh groceries, food products and everyday household essentials at competitive wholesale and retail prices.',
        'points' => ['Fresh vegetables, fruits and grocery items', 'Rice, flour, sugar and essential food products', 'Household and cleaning products', 'Personal care and daily essentials', 'Wholesale supplies for shops and businesses', 'Affordable retail shopping for families'],
    ],
    'ezymart' => [
        'order' => 3,
        'name' => 'EZYMART.LK',
        'tag' => 'Beauty & Cosmetics',
        'text' => 'Your online destination for quality beauty, cosmetics and personal care products, bringing modern beauty essentials to customers across Sri Lanka.',
        'points' => ['Skincare and facial care products', 'Makeup and cosmetic essentials', 'Hair care and styling products', 'Perfumes and fragrances', 'Personal hygiene products', 'Beauty accessories and lifestyle essentials'],
    ],
    'sindu' => [
        'order' => 4,
        'name' => 'SINDU.LK',
        'tag' => 'Music & Entertainment',
        'text' => 'Your destination for musical instruments, professional audio equipment and entertainment essentials for musicians, artists, schools and music enthusiasts.',
        'points' => ['Musical instruments and accessories', 'Speakers, amplifiers and sound systems', 'Microphones and audio recording equipment', 'DJ equipment and entertainment accessories', 'School music equipment and supplies', 'Professional audio solutions'],
    ],
    'agro' => [
        'order' => 5,
        'name' => 'Jayathissa Lanka Agro',
        'tag' => 'Agriculture • Fertilizers • Agro Supplies',
        'text' => 'Supporting Sri Lankan agriculture with quality agricultural products, fertilizers and essential farming supplies for farmers, agricultural businesses and communities.',
        'points' => ['Agricultural fertilizers and soil nutrients', 'Organic and inorganic fertilizers', 'Seeds and planting materials', 'Agricultural chemicals and crop protection products', 'Farming tools and equipment', 'Irrigation and agricultural accessories', 'Agricultural supplies for farmers and traders', 'Wholesale and retail agro product distribution'],
    ],
    'technologies' => [
        'order' => 7,
        'name' => 'Jayathissa Lanka Technologies',
        'tag' => 'IT Solutions',
        'text' => 'Delivering innovative technology solutions, reliable IT equipment and digital services to support individuals, businesses and modern organizations.',
        'points' => ['Desktop computers and laptops', 'Computer hardware and accessories', 'Printers, networking and IT equipment', 'Software installation and configuration', 'Website design and development', 'Business management systems', 'Technical support and IT maintenance', 'Digital transformation solutions'],
    ],
    'pay' => [
        'order' => 8,
        'name' => 'Jayathissa Lanka Pay',
        'tag' => 'Digital Payments • Utility Bills • Payment Centre',
        'text' => 'Your convenient everyday digital payment centre, providing accessible and secure payment solutions for individuals, families and businesses.',
        'points' => ['Mobile phone reloads and bill payments', 'Mobile and internet package payments', 'Electricity and water bill payments', 'Digital payment services', 'Everyday utility payment facilities', 'Merchant payment solutions', 'Convenient payment assistance', 'Daily transaction services'],
    ],
    'fashion' => [
        'order' => 9,
        'name' => 'Jayathissa Lanka Fashion & Lifestyle',
        'tag' => 'Fashion & Lifestyle',
        'text' => 'Bringing together fashion, personal style and everyday lifestyle essentials with products designed for modern customers.',
        'points' => ["Men's and women's fashion", 'Clothing and accessories', 'Footwear and fashion essentials', 'Bags and lifestyle accessories', 'Everyday fashion products', 'Selected lifestyle and personal accessories'],
    ],
    'spares' => [
        'order' => 10,
        'name' => 'Jayathissa Lanka Spares',
        'tag' => 'Heavy Vehicles • Modifications • Genuine Spare Parts',
        'text' => 'Your trusted destination for heavy vehicle spare parts, genuine automotive components and professional vehicle modification products.',
        'points' => ['Heavy vehicle spare parts and accessories', 'Genuine Ashok Leyland spare parts', 'Bus and truck body components', 'Vehicle lighting and electrical accessories', 'Interior and exterior vehicle accessories', 'Bus modification parts and equipment', 'Automotive fittings and accessories', 'Replacement components and maintenance supplies'],
    ],
    'lubricants' => [
        'order' => 11,
        'embed' => 'https://sites.google.com/view/jayathissalankalubricants-offi/full-page-embed',
        'name' => 'Jayathissa Lanka Lubricants',
        'tag' => 'Engine Oils • Automotive Lubricants • Coolants',
        'text' => 'Providing quality automotive lubricants and essential vehicle maintenance products for cars, buses, trucks, motorcycles and agricultural machinery.',
        'points' => [],
    ],
    'mobile' => [
        'order' => 12,
        'embed' => 'https://sites.google.com/view/jayathissalankamobile-official/full-page-embed',
        'name' => 'Jayathissa Lanka Mobile',
        'tag' => 'Brand New • Used • Buy & Sell',
        'text' => 'Your destination for brand-new and carefully selected pre-owned smartphones at competitive prices.',
        'points' => [],
    ],
];

if ($slug === 'express') {
    redirect('express.php');
}
if (!isset($catalog[$slug])) {
    redirect('divisions.php');
}

$page = $catalog[$slug];
if (!empty($page['embed'])) {
    redirect($page['embed']);
}
$metaDescription = $page['text'];
$pageTitle = $page['name'] . ' – ' . COMPANY_NAME;
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$waDigits = preg_replace('/\D+/', '', (string)$sitePhone);
if (str_starts_with($waDigits, '0')) {
    $waDigits = '94' . substr($waDigits, 1);
}

require __DIR__ . '/includes/header.php';
?>
    <section class="jcc-division-page">
        <div class="container">
            <p class="jcc-division-kicker">Division <?= e(str_pad((string)$page['order'], 2, '0', STR_PAD_LEFT)) ?></p>
            <h1><?= e($page['name']) ?></h1>
            <p class="jcc-division-tag"><?= e($page['tag']) ?></p>
            <p class="jcc-division-lead"><?= e($page['text']) ?></p>
            <?php if ($page['points']): ?>
                <ul class="jcc-division-points">
                    <?php foreach ($page['points'] as $point): ?>
                        <li><?= e($point) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-jcc-navy rounded-3 px-4" href="<?= e(url('contact.php?subject=' . rawurlencode('Enquiry: ' . $page['name']))) ?>">Make an enquiry</a>
                <?php if ($waDigits !== ''): ?>
                    <a class="btn btn-jcc-gold rounded-3 px-4" href="https://wa.me/<?= e($waDigits) ?>?text=<?= e(rawurlencode('Hello, I would like to enquire about ' . $page['name'] . '.')) ?>" target="_blank" rel="noopener">WhatsApp</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php require __DIR__ . '/includes/footer.php'; ?>
