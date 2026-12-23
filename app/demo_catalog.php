<?php

function getDemoCatalogCategories(): array
{
    return [
        [
            'id' => 'sneakers',
            'name' => 'Sneakers',
            'description' => 'Everyday sneaker styles.',
            'image' => 'assets/images/product-photos/sneakers/demo-001-ivory.jpg',
            'image_alt' => 'Ivory leather sneaker'
        ],
        [
            'id' => 'casual-shoes',
            'name' => 'Casual Shoes',
            'description' => 'Relaxed shoes for daily wear.',
            'image' => 'assets/images/product-photos/casual-shoes/demo-021-navy.jpg',
            'image_alt' => 'Casual slip-on footwear'
        ],
        [
            'id' => 'formal-shoes',
            'name' => 'Formal Shoes',
            'description' => 'Polished styles for formal occasions.',
            'image' => 'assets/images/product-photos/formal-shoes/demo-039-senator-wingtip.jpg',
            'image_alt' => 'Senator Wingtip dress shoes'
        ],
        [
            'id' => 'sports-shoes',
            'name' => 'Sports Shoes',
            'description' => 'Athletic and training footwear.',
            'image' => 'assets/images/product-photos/sports-shoes/demo-048-blue.jpg',
            'image_alt' => 'Sport trainers'
        ],
        [
            'id' => 'sandals',
            'name' => 'Sandals',
            'description' => 'Open footwear for warm-weather comfort.',
            'image' => 'assets/images/product-photos/sandals/demo-064-palmweave-flat.jpg',
            'image_alt' => 'Palmweave Flat sandals'
        ]
    ];
}

function getDemoCatalogProductDefinitions(): array
{
    return [
        'sneakers' => [
            ['Krahila Ivory Leather Sneaker', 'Krahila', 1899, 'Ivory leather low-top sneaker with a clean everyday profile.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43'], ['Ivory','Black','Stone']],
            ['Metro Court Low', 'MetroMark', 2199, 'Fictional court-inspired low sneaker for relaxed city wear.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43'], ['White','Navy','Sand']],
            ['Harbor Canvas 5', 'NorthPier', 1699, 'Fictional lightweight canvas sneaker with simple detailing.', 'assets/images/urban-running-shoes.jpg', ['37','38','39','40','41','42'], ['Navy','Cream','Rust']],
            ['Cityline Mono', 'Krahila', 1999, 'Fictional monochrome sneaker with cushioned daily comfort.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43'], ['Black','White','Gray']],
            ['Solace Suede Runner', 'Velora', 2499, 'Fictional suede-panel runner with a soft streetwear finish.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44'], ['Tan','Olive','Navy']],
            ['Palma Street Sneaker', 'Palm & Sole', 1799, 'Fictional breathable street sneaker for warm Philippine weather.', 'assets/images/ivory-leather-sneakers.jpg', ['37','38','39','40','41','42'], ['Beige','White','Black']],
            ['Ridge Cup Sole', 'Ridgeline', 2899, 'Fictional cup-sole sneaker with reinforced visual panels.', 'assets/images/ivory-leather-sneakers.jpg', ['39','40','41','42','43','44'], ['Black','Bone','Green']],
            ['Bayview Retro', 'Baycraft', 2299, 'Fictional retro court sneaker with layered construction.', 'assets/images/urban-running-shoes.jpg', ['38','39','40','41','42','43'], ['White','Red','Navy']],
            ['Miro Highline', 'MiroWear', 2599, 'Fictional highline sneaker with textured heel detailing.', 'assets/images/ivory-leather-sneakers.jpg', ['39','40','41','42','43','44'], ['Gray','White','Black']],
            ['Tala Canvas Classic', 'Tala', 1599, 'Fictional classic canvas sneaker with a lightweight feel.', 'assets/images/ivory-leather-sneakers.jpg', ['37','38','39','40','41','42','43'], ['Cream','Blue','Pink']],
            ['Canyon Patch Sneaker', 'Canyon Standard', 2799, 'Fictional patchwork-inspired sneaker for expressive casual looks.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44'], ['Brown','Cream','Blue']],
            ['Aster Minimal Court', 'Aster', 2099, 'Fictional minimal court sneaker with subtle stitched accents.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43'], ['White','Black','Taupe']],
            ['Quay Mixed-Material Low', 'Quaybound', 2399, 'Fictional mixed-material sneaker with mesh and synthetic overlays.', 'assets/images/sport-trainers.jpg', ['39','40','41','42','43','44'], ['Charcoal','Blue','White']],
            ['Luzon Weekend Sneaker', 'Luzon Ave', 1899, 'Fictional relaxed weekend sneaker with padded comfort.', 'assets/images/ivory-leather-sneakers.jpg', ['37','38','39','40','41','42','43'], ['Sand','Navy','White']],
            ['Onyx Flex Lace', 'Onyx & Alder', 2699, 'Fictional flexible lace-up sneaker with a sculpted sole.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44'], ['Black','Gray','White']],
            ['Pebble Day Sneaker', 'PebbleForm', 1799, 'Fictional everyday sneaker with soft neutral accents.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43'], ['Stone','Cream','Sage']],
            ['Orbit Panel Sneaker', 'Orbit Lane', 2999, 'Fictional panelled sneaker with a modern layered profile.', 'assets/images/sport-trainers.jpg', ['39','40','41','42','43','44'], ['White','Orange','Blue']],
            ['Sierra Trail Low', 'Sierra Works', 3199, 'Fictional trail-inspired low sneaker for light urban terrain.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44'], ['Khaki','Black','Green']],
            ['Ramon Heritage Cup', 'Ramon Street', 2399, 'Fictional heritage-style cup sole with understated Krahila-inspired details.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43','44'], ['Brown','Cream','Black']],
            ['Noirline Skate Low', 'Noirline', 1999, 'Fictional durable skate-inspired low sneaker with a flat profile.', 'assets/images/ivory-leather-sneakers.jpg', ['38','39','40','41','42','43','44'], ['Black','Charcoal','White']]
        ],
        'casual-shoes' => [
            ['Casual Slip-ons', 'Krahila', 1499, 'Fictional easy slip-on casual shoe for relaxed daily wear.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43'], ['Navy','Beige','Black']],
            ['Sunday Canvas Loafer', 'Sunday Works', 1799, 'Fictional canvas loafer with an easy pull-on silhouette.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43'], ['Cream','Blue','Gray']],
            ['Tidewalk Moc', 'Tidewalk', 2099, 'Fictional moccasin-inspired shoe with stitch detailing.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Tan','Navy','Brown']],
            ['Rover Knit Slip', 'Rover & Co', 1899, 'Fictional flexible knit slip-on for all-day comfort.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43'], ['Gray','Black','Navy']],
            ['Palm Court Espadrille', 'Palm & Sole', 1699, 'Fictional espadrille-inspired casual shoe for warm days.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42'], ['Natural','Blue','Red']],
            ['Kanto Soft Derby', 'Kanto', 2199, 'Fictional soft-derby casual shoe with a supple upper.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Brown','Black','Tan']],
            ['Bayside Penny Slip', 'Baycraft', 2299, 'Fictional penny-inspired slip-on with polished simplicity.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Black','Brown','Burgundy']],
            ['Haven Twin-Gore', 'Haven', 1999, 'Fictional twin-gore casual shoe for convenient everyday use.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43'], ['Beige','Charcoal','Black']],
            ['Seaside Deck Shoe', 'NorthPier', 1899, 'Fictional deck shoe with a relaxed nautical character.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Blue','Navy','Cream']],
            ['Makati Weekend Mule', 'MetroMark', 1599, 'Fictional open-back mule for convenient weekend wear.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42'], ['Sand','Black','White']],
            ['Nami Flexible Boat Shoe', 'Nami', 2099, 'Fictional flexible boat-style casual shoe with a low profile.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43','44'], ['Tan','Blue','White']],
            ['Avenue Cork Slip', 'Aster', 1799, 'Fictional cork-inspired casual slip-on with neutral tones.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43'], ['Natural','Brown','Black']],
            ['Softstep Buckle Mule', 'PebbleForm', 1699, 'Fictional buckle mule with a cushioned casual upper.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42'], ['Black','Stone','Tan']],
            ['Mabini Woven Slip', 'Ramon Street', 1999, 'Fictional woven-front slip-on inspired by relaxed city style.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Brown','Navy','Cream']],
            ['Orchid Ease Casual', 'Velora', 1899, 'Fictional lightweight casual shoe with soft tonal accents.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42','43'], ['Pink','Cream','Gray']]
        ],
        'formal-shoes' => [
            ['Krahila Oxford Noir', 'Krahila', 3299, 'Fictional polished Oxford-inspired formal shoe.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Black','Brown']],
            ['Civic Cap-Toe', 'MetroMark', 3499, 'Fictional cap-toe formal shoe with restrained detailing.', 'assets/images/ivory-leather-sneakers.jpg', ['39','40','41','42','43','44'], ['Black','Burgundy']],
            ['Bergamo Derby Classic', 'Bergamo', 3799, 'Fictional derby formal shoe with a balanced silhouette.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Brown','Black']],
            ['Senator Wingtip', 'Civic Hall', 3999, 'Fictional wingtip formal shoe for polished occasions.', 'assets/images/ivory-leather-sneakers.jpg', ['40','41','42','43','44','45'], ['Black','Tan']],
            ['Malaca Plain Toe', 'Ramon Street', 3199, 'Fictional plain-toe formal shoe with clean lines.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Brown','Black']],
            ['Luxe Tuxedo Loafer', 'Velora', 4299, 'Fictional formal loafer with a refined low profile.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Black','Navy']],
            ['Esquire Monk Strap', 'Esquire Form', 4599, 'Fictional monk-strap formal shoe with a strong shaped profile.', 'assets/images/ivory-leather-sneakers.jpg', ['40','41','42','43','44','45'], ['Brown','Black']],
            ['Manila Penny Formal', 'Luzon Ave', 3499, 'Fictional formal penny loafer with warm formal tones.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Burgundy','Brown','Black']],
            ['Aldo Court Derby', 'Alder', 3699, 'Fictional modern derby formal shoe for office wear.', 'assets/images/ivory-leather-sneakers.jpg', ['39','40','41','42','43','44'], ['Black','Dark Brown']],
            ['Harper Wholecut', 'Harper & Stone', 4899, 'Fictional wholecut formal shoe with a minimalist upper.', 'assets/images/casual-slip-ons.jpg', ['40','41','42','43','44','45'], ['Black','Oxblood']],
            ['Solstice Tassel Loafer', 'Solstice', 4099, 'Fictional tassel loafer with formal detailing.', 'assets/images/casual-slip-ons.jpg', ['39','40','41','42','43','44'], ['Brown','Black','Burgundy']],
            ['Emerald Gala Patent', 'Emerald Standard', 4999, 'Fictional gala-style formal shoe with a polished finish.', 'assets/images/casual-slip-ons.jpg', ['40','41','42','43','44','45'], ['Black','White']]
        ],
        'sports-shoes' => [
            ['Urban Running Shoes', 'Krahila', 2299, 'Fictional daily running shoes for movement and training.', 'assets/images/urban-running-shoes.jpg', ['38','39','40','41','42','43','44'], ['Blue','Black','White']],
            ['Sport Trainers', 'Krahila', 1799, 'Fictional versatile sport trainers for practice sessions.', 'assets/images/sport-trainers.jpg', ['38','39','40','41','42','43','44'], ['Black','Red','Gray']],
            ['Tempo Pace 3', 'TempoRun', 3199, 'Fictional lightweight pace trainer for regular road workouts.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44','45'], ['Lime','Black','White']],
            ['Aero Court Trainer', 'AeroMark', 2799, 'Fictional court trainer with lateral support styling.', 'assets/images/sport-trainers.jpg', ['39','40','41','42','43','44'], ['White','Blue','Red']],
            ['Summit Trail GTX Lite', 'Sierra Works', 3999, 'Fictional lightweight trail trainer for mixed surfaces.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44','45'], ['Green','Black','Orange']],
            ['Volt Sprint 5', 'Volt Athletics', 3499, 'Fictional sprint-inspired training shoe with visual speed cues.', 'assets/images/sport-trainers.jpg', ['39','40','41','42','43','44','45'], ['Yellow','Black','Gray']],
            ['Core Flex Gym', 'Coreform', 2499, 'Fictional flexible gym trainer for varied studio movement.', 'assets/images/sport-trainers.jpg', ['37','38','39','40','41','42','43'], ['Gray','Pink','Black']],
            ['Hydra Swim Cross', 'HydraActive', 2899, 'Fictional quick-dry cross trainer for poolside and fitness use.', 'assets/images/sport-trainers.jpg', ['38','39','40','41','42','43','44'], ['Turquoise','Black','White']],
            ['Altitude Hike Pro', 'Ridgeline', 4199, 'Fictional sturdy hike-style athletic shoe for outdoor walks.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44','45'], ['Brown','Green','Black']],
            ['Court Ace Serve', 'AcePoint', 2699, 'Fictional court shoe inspired by racket sports.', 'assets/images/sport-trainers.jpg', ['38','39','40','41','42','43','44'], ['White','Green','Blue']],
            ['Vector Interval 2', 'Vector Lane', 2999, 'Fictional interval trainer with a stable everyday gym profile.', 'assets/images/sport-trainers.jpg', ['39','40','41','42','43','44','45'], ['Red','Black','White']],
            ['Pulse Step Walking', 'Pulse', 2199, 'Fictional walking shoe with a cushioned demonstration sole.', 'assets/images/urban-running-shoes.jpg', ['37','38','39','40','41','42','43'], ['Lavender','Gray','Pink']],
            ['Storm Run Shield', 'Stormmark', 3799, 'Fictional weather-inspired running shoe for wet roads.', 'assets/images/urban-running-shoes.jpg', ['39','40','41','42','43','44','45'], ['Navy','Black','Gray']],
            ['Champion Indoor', 'Tala', 2399, 'Fictional indoor court trainer for light practice and agility drills.', 'assets/images/sport-trainers.jpg', ['38','39','40','41','42','43','44'], ['White','Red','Blue']],
            ['Kinestep Balance', 'Kinetica', 2599, 'Fictional balance-focused trainer for low-impact fitness routines.', 'assets/images/sport-trainers.jpg', ['37','38','39','40','41','42','43'], ['Mint','Gray','Black']]
        ],
        'sandals' => [
            ['Harbor Comfort Slide', 'NorthPier', 899, 'Fictional soft everyday slide sandal.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Black','Navy','Sand']],
            ['Palmweave Flat', 'Palm & Sole', 1299, 'Fictional woven flat sandal for relaxed warm-weather wear.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Natural','Brown','Black']],
            ['Tidepool Strap', 'Tidewalk', 1099, 'Fictional adjustable strap sandal for beach and city use.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Blue','Teal','White']],
            ['Cove Rubber Slide', 'Cove', 799, 'Fictional lightweight rubber slide for poolside use.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42','43'], ['Black','Green','Yellow']],
            ['Maya Braided Thong', 'Maya', 1199, 'Fictional braided thong sandal with simple styling.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Tan','Cream','Black']],
            ['Riverside Sport Sandal', 'Riverside', 1499, 'Fictional sport sandal with adjustable demonstration straps.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42','43'], ['Black','Olive','Orange']],
            ['Solstice Cork Slide', 'Solstice', 1399, 'Fictional cork-style slide with neutral summer tones.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Natural','Brown','Pink']],
            ['Bamboo Soft-Step', 'Bamboo & Grain', 999, 'Fictional soft-step sandal with a broad comfortable strap.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42','43'], ['Beige','Black','White']],
            ['Island Walker', 'Isla', 1599, 'Fictional walking sandal for warm-weather errands and travel.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42','43'], ['Khaki','Brown','Navy']],
            ['Glide Buckle Sandal', 'Velora', 1299, 'Fictional buckle sandal with a streamlined upper.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Black','Tan','Red']],
            ['Sundown Fisherman', 'Sundown', 1799, 'Fictional closed-toe fisherman sandal with ventilated panels.', 'assets/images/casual-slip-ons.jpg', ['38','39','40','41','42','43','44'], ['Brown','Black','Tan']],
            ['Luna Arch Slide', 'Luna', 1499, 'Fictional arch-support-inspired slide for relaxed daily wear.', 'assets/images/casual-slip-ons.jpg', ['36','37','38','39','40','41','42'], ['Cream','Lavender','Navy']],
            ['Dapitan City Sandal', 'Ramon Street', 1199, 'Fictional city sandal with an adjustable closure and flat sole.', 'assets/images/casual-slip-ons.jpg', ['37','38','39','40','41','42','43'], ['Sand','Black','Brown']]
        ]
    ];
}

function getDemoCatalogProducts(): array
{
    static $products = null;

    if ($products !== null) {
        return $products;
    }

    $photoMap = require __DIR__ . '/generated_catalog_images.php';
    $categoryNames = [
        'sneakers' => 'Sneakers',
        'casual-shoes' => 'Casual Shoes',
        'formal-shoes' => 'Formal Shoes',
        'sports-shoes' => 'Sports Shoes',
        'sandals' => 'Sandals'
    ];
    $products = [];
    $productNumber = 1;
    $variantNumber = 1;
    $colors = ['Ivory','Black','White','Navy','Sand','Stone','Blue','Gray','Brown','Tan','Olive','Red','Green','Cream','Orange','Pink','Beige','Charcoal','Burgundy','Khaki'];

    foreach (getDemoCatalogProductDefinitions() as $categoryId => $definitions) {
        foreach ($definitions as $definition) {
            [
                $name,
                $brand,
                $price,
                $description,
                $image,
                $sizes,
                $optionColors
            ] = $definition;

            $productId = 'demo-' . str_pad((string) $productNumber, 3, '0', STR_PAD_LEFT);
            $sku = 'KRA-DEMO-' . str_pad((string) $productNumber, 3, '0', STR_PAD_LEFT);
            $variants = [];
            $displayImage = match ($productId) {
                'demo-001' => 'assets/images/product-photos/demo-001-streetpro-sneaker.jpg',
                'demo-021' => 'assets/images/product-photos/casual-shoes/demo-021-navy.jpg',
                'demo-036' => 'assets/images/product-photos/demo-036-elite-formal.jpg',
                'demo-048' => 'assets/images/product-photos/demo-048-runflex-running.jpg',
                'demo-049' => 'assets/images/product-photos/demo-049-sportmax-training.jpg',
                'demo-063' => 'assets/images/product-photos/demo-063-comfort-sandal.jpg',
                default => 'assets/images/products/' . $productId . '.png'
            };
            $colorImages = [];
            $generated = isset($photoMap[$productId]) && is_file(__DIR__.'/../public/'.$photoMap[$productId]);
            if ($generated) {
                $colorImages[$optionColors[0]] = $photoMap[$productId];
            }
            foreach ($optionColors as $option) {
                $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $option));
                $base = "assets/images/product-photos/$categoryId/$productId-$slug";
                foreach (['jpg', 'png', 'webp'] as $extension) {
                    if (is_file(__DIR__ . "/../public/$base.$extension")) {
                        $colorImages[$option] = "$base.$extension";
                        break;
                    }
                }
            }
            $colorImages[$optionColors[0]] ??= $displayImage;
            $displayImage = $colorImages[$optionColors[0]];
            $cleanDescription = trim(preg_replace(
                '/^(Fictional\s+)/i',
                '',
                $description
            ));

            foreach (array_slice($sizes, 0, 5) as $sizeIndex => $size) {
                $color = $optionColors[$sizeIndex % count($optionColors)];
                $stock = 8 + (($productNumber * 7 + $sizeIndex * 3) % 55);
                $variants[] = [
                    'id' => 'demo-var-' . str_pad((string) $variantNumber, 4, '0', STR_PAD_LEFT),
                    'product_id' => $productId,
                    'size' => $size,
                    'color' => $color,
                    'stock_quantity' => $stock,
                    'reorder_level' => $stock < 25 ? 8 : 5
                ];
                $variantNumber++;
            }

            $products[] = [
                'id' => $productId,
                'sku' => $sku,
                'name' => $name,
                'brand' => $brand,
                'category_id' => $categoryId,
                'category_name' => $categoryNames[$categoryId],
                'description' => $cleanDescription,
                'price' => (float) $price,
                'color_images' => $colorImages,
                'generated_preview' => $generated || $productId === 'demo-021',
                'image' => $displayImage,
                'image_alt' => $name . ' product',
                'sizes' => $sizes,
                'colors' => array_values(array_unique($optionColors)),
                'variants' => $variants
            ];

            $productNumber++;
        }
    }

    if (PHP_SAPI !== 'cli' || getenv('KRAHILA_CATALOG_SIZE') !== '75') {
        require_once __DIR__ . '/catalog_target.php';
        $products = targetCatalog($products);
    }
    return $products;
}

function findDemoCatalogProduct(string $productId): ?array
{
    foreach (getDemoCatalogProducts() as $product) {
        if ($product['id'] === $productId) {
            return $product;
        }
    }

    return null;
}
