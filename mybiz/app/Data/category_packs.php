<?php
declare(strict_types=1);

/**
 * Category packs v1 (PRD §15.2, Phase 3): specialised labels, extra fields, tag vocabularies, booking mode,
 * live-status presets, starter content and default section order. Same base schema for every category —
 * extra fields are stored in each row's `attrs` JSON column.
 *
 * Seeded into categories.config (admin-editable afterwards).
 */
return [
    'restaurant' => [
        'labels' => ['catalog' => 'Menu', 'team' => 'Our Team', 'booking' => 'Reserve a Table', 'delivery' => 'Delivery & Takeaway', 'pricing_plans' => 'Set Menus & Packages'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'veg', 'label' => 'Veg'], ['value' => 'nonveg', 'label' => 'Non-veg'], ['value' => 'jain', 'label' => 'Jain'],
                    ['value' => 'vegan', 'label' => 'Vegan'], ['value' => 'spicy', 'label' => 'Spicy'], ['value' => 'todays_special', 'label' => "Today's special"],
                    ['value' => 'chef_pick', 'label' => "Chef's pick"], ['value' => 'bestseller', 'label' => 'Bestseller'], ['value' => 'new', 'label' => 'New']],
                'extra' => [
                    ['name' => 'spice_level', 'type' => 'select', 'label' => 'Spice level', 'options' => [['value' => '', 'label' => '—'], ['value' => 'mild', 'label' => 'Mild 🌶'], ['value' => 'medium', 'label' => 'Medium 🌶🌶'], ['value' => 'hot', 'label' => 'Hot 🌶🌶🌶']]],
                    ['name' => 'allergens', 'type' => 'text', 'label' => 'Allergens (e.g. nuts, gluten, dairy)', 'max' => 120],
                ],
            ],
        ],
        'booking' => ['mode' => 'table', 'cta' => 'Request a table'],
        'live_presets' => ['Fresh batch just out of the oven!', 'Happy hour is on now', 'Kitchen closes in 30 minutes', 'Fully booked tonight — walk-ins at the bar'],
        'order' => ['offers', 'links', 'catalog', 'qr_table_menu', 'happy_hour', 'combo', 'booking', 'hours', 'delivery', 'gallery', 'testimonials', 'reviews', 'events', 'team', 'faq', 'leads', 'contact'],
        'starter' => [
            ['title' => 'Sample: House special thali', 'description' => 'Replace me with your signature dish — what makes it special?', 'price' => 250, 'tags' => ['veg', 'bestseller']],
            ['title' => 'Sample: Masala chai', 'description' => 'Brewed fresh all day.', 'price' => 40, 'tags' => ['veg']],
        ],
    ],
    'hotel' => [
        'labels' => ['catalog' => 'Rooms', 'booking' => 'Check Availability', 'team' => 'Your Hosts', 'pricing_plans' => 'Packages', 'hours' => 'Reception hours'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'wifi', 'label' => 'Wi-Fi'], ['value' => 'ac', 'label' => 'Air-conditioned'], ['value' => 'breakfast', 'label' => 'Breakfast included'],
                    ['value' => 'sea_view', 'label' => 'Sea view'], ['value' => 'balcony', 'label' => 'Balcony'], ['value' => 'pool', 'label' => 'Pool access'],
                    ['value' => 'parking', 'label' => 'Parking'], ['value' => 'pet_friendly', 'label' => 'Pet friendly']],
                'extra' => [
                    ['name' => 'capacity', 'type' => 'number', 'label' => 'Max guests'],
                    ['name' => 'bed', 'type' => 'text', 'label' => 'Beds (e.g. 1 king)', 'max' => 60],
                    ['name' => 'price_note', 'type' => 'text', 'label' => 'Price note (e.g. per night, seasonal rates)', 'max' => 80],
                ],
            ],
        ],
        'booking' => ['mode' => 'stay', 'cta' => 'Check availability'],
        'live_presets' => ['Rooms available tonight', 'Fully booked tonight', 'Last-minute deal: 20% off tonight'],
        'order' => ['offers', 'catalog', 'booking', 'check_in', 'amenities', 'ota_links', 'airport_pickup', 'nearby', 'gallery', 'pricing_plans', 'testimonials', 'reviews', 'links', 'faq', 'team', 'hours', 'events', 'contact'],
        'starter' => [
            ['title' => 'Sample: Deluxe double room', 'description' => 'Bright room with garden view. Replace with your room details.', 'price' => 3500, 'tags' => ['wifi', 'ac', 'breakfast'], 'attrs' => ['capacity' => 2, 'bed' => '1 queen', 'price_note' => 'per night']],
        ],
    ],
    'sports' => [
        'labels' => ['events' => 'Fixtures & Results', 'team' => 'Squad', 'catalog' => 'Membership & Merch', 'gallery' => 'Match Gallery', 'booking' => 'Join the Club', 'pricing_plans' => 'Membership', 'fanwall' => 'Fan Wall'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'merch', 'label' => 'Merchandise'], ['value' => 'membership', 'label' => 'Membership'], ['value' => 'bestseller', 'label' => 'Bestseller']],
            ],
            'events' => [
                'extra' => [
                    ['name' => 'competition', 'type' => 'text', 'label' => 'Competition (e.g. City League)', 'max' => 80],
                    ['name' => 'home_team', 'type' => 'text', 'label' => 'Home team', 'max' => 60],
                    ['name' => 'away_team', 'type' => 'text', 'label' => 'Away team', 'max' => 60],
                    ['name' => 'home_score', 'type' => 'number', 'label' => 'Home score (after the match)'],
                    ['name' => 'away_score', 'type' => 'number', 'label' => 'Away score'],
                ],
            ],
            'team_members' => [
                'extra' => [
                    ['name' => 'position', 'type' => 'select', 'label' => 'Position', 'options' => [['value' => '', 'label' => '—'], ['value' => 'Goalkeeper', 'label' => 'Goalkeeper'], ['value' => 'Defender', 'label' => 'Defender'], ['value' => 'Midfielder', 'label' => 'Midfielder'], ['value' => 'Forward', 'label' => 'Forward'], ['value' => 'Coach', 'label' => 'Coach / Staff']]],
                    ['name' => 'stat', 'type' => 'text', 'label' => 'Season stat (e.g. 12 goals)', 'max' => 40],
                ],
            ],
        ],
        'booking' => ['mode' => 'trial', 'cta' => 'Request a trial session'],
        'live_presets' => ['🔴 Match LIVE now', 'Half time', 'Full time — thanks for the support!', 'Training cancelled today'],
        'order' => ['offers', 'events', 'league_table', 'season_archive', 'fanwall', 'team', 'gallery', 'pricing_plans', 'catalog', 'merch', 'booking', 'video', 'links', 'faq', 'reviews', 'contact'],
        'starter' => [],
    ],
    'flowers' => [
        'labels' => ['catalog' => 'Bouquets & Occasions', 'delivery' => 'Same-day Delivery', 'booking' => 'Custom Bouquet Request'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'birthday', 'label' => 'Birthday'], ['value' => 'wedding', 'label' => 'Wedding'], ['value' => 'anniversary', 'label' => 'Anniversary'],
                    ['value' => 'valentines', 'label' => "Valentine's"], ['value' => 'mothers_day', 'label' => "Mother's Day"], ['value' => 'sympathy', 'label' => 'Sympathy'],
                    ['value' => 'same_day', 'label' => 'Same-day delivery'], ['value' => 'bestseller', 'label' => 'Bestseller'],
                    ['value' => 'festival', 'label' => 'Festivals & puja']],
                'extra' => [['name' => 'addons', 'type' => 'text', 'label' => 'Add-ons (e.g. card, chocolates)', 'max' => 120]],
            ],
        ],
        'booking' => ['mode' => 'appointment', 'cta' => 'Request a custom bouquet'],
        'live_presets' => ['Fresh stock just arrived 🌷', 'Same-day delivery closes at 3 PM', "Valentine's pre-orders open"],
        'order' => ['offers', 'catalog', 'occasions', 'delivery', 'gallery', 'booking', 'bouquet_request', 'testimonials', 'reviews', 'links', 'faq', 'hours', 'contact'],
        'starter' => [
            ['title' => 'Sample: Classic red roses (12)', 'description' => 'Hand-tied bouquet. Replace with your bestseller.', 'price' => 899, 'tags' => ['valentines', 'anniversary', 'same_day']],
        ],
    ],
    'salon' => [
        'labels' => ['catalog' => 'Services', 'team' => 'Our Stylists', 'booking' => 'Book an Appointment', 'pricing_plans' => 'Packages', 'gallery' => 'Before & After'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'women', 'label' => 'Women'], ['value' => 'men', 'label' => 'Men'], ['value' => 'kids', 'label' => 'Kids'],
                    ['value' => 'popular', 'label' => 'Popular'], ['value' => 'new', 'label' => 'New']],
                'extra' => [['name' => 'duration', 'type' => 'text', 'label' => 'Duration (e.g. 45 min)', 'max' => 30]],
            ],
        ],
        'booking' => ['mode' => 'appointment', 'cta' => 'Request an appointment', 'services_from_catalog' => true],
        'live_presets' => ['Walk-ins welcome right now', 'Fully booked today', 'Slots open this evening'],
        'order' => ['offers', 'catalog', 'booking', 'team', 'before_after', 'health_badges', 'gallery', 'pricing_plans', 'testimonials', 'reviews', 'hours', 'faq', 'links', 'contact'],
        'starter' => [
            ['title' => 'Sample: Haircut & styling', 'description' => 'Consultation, wash, cut and blow-dry.', 'price' => 600, 'tags' => ['women', 'popular'], 'attrs' => ['duration' => '45 min']],
        ],
    ],
    'gym' => [
        'labels' => ['catalog' => 'Classes', 'team' => 'Trainers', 'booking' => 'Book a Free Trial', 'pricing_plans' => 'Membership Plans', 'events' => 'Batches & Events'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'beginner', 'label' => 'Beginner friendly'], ['value' => 'strength', 'label' => 'Strength'], ['value' => 'cardio', 'label' => 'Cardio'],
                    ['value' => 'yoga', 'label' => 'Yoga'], ['value' => 'kids', 'label' => 'Kids'], ['value' => 'women_only', 'label' => 'Women only']],
                'extra' => [
                    ['name' => 'schedule', 'type' => 'text', 'label' => 'Schedule (e.g. Mon/Wed/Fri 7 AM)', 'max' => 80],
                    ['name' => 'level', 'type' => 'select', 'label' => 'Level', 'options' => [['value' => '', 'label' => '—'], ['value' => 'Beginner', 'label' => 'Beginner'], ['value' => 'Intermediate', 'label' => 'Intermediate'], ['value' => 'Advanced', 'label' => 'Advanced']]],
                ],
            ],
        ],
        'booking' => ['mode' => 'trial', 'cta' => 'Book my free trial'],
        'live_presets' => ['Class starting in 15 minutes', 'Gym is quiet right now', 'New batch starts Monday'],
        'order' => ['offers', 'pricing_plans', 'catalog', 'booking', 'trial_booking', 'batches', 'countdown', 'team', 'gallery', 'testimonials', 'events', 'hours', 'faq', 'reviews', 'contact'],
        'starter' => [
            ['title' => 'Sample: Morning HIIT', 'description' => '45-minute high-intensity class.', 'price' => null, 'tags' => ['cardio', 'beginner'], 'attrs' => ['schedule' => 'Mon/Wed/Fri 7 AM', 'level' => 'Beginner']],
        ],
    ],
    // ---------------- Category packs v2 (Phase 4)
    'store' => [
        'labels' => ['catalog' => 'Products', 'offers' => 'This Week\'s Offers', 'delivery' => 'Home Delivery', 'loyalty' => 'Loyalty Card'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'in_stock', 'label' => 'In stock'], ['value' => 'new', 'label' => 'New arrival'], ['value' => 'organic', 'label' => 'Organic'],
                    ['value' => 'local', 'label' => 'Local produce'], ['value' => 'bestseller', 'label' => 'Bestseller'], ['value' => 'on_offer', 'label' => 'On offer']],
                'extra' => [
                    ['name' => 'unit', 'type' => 'text', 'label' => 'Unit (e.g. 1 kg, 500 ml, pack of 6)', 'max' => 30],
                    ['name' => 'brand', 'type' => 'text', 'label' => 'Brand', 'max' => 60],
                ],
            ],
        ],
        'booking' => ['mode' => 'appointment', 'cta' => 'Request a delivery slot'],
        'live_presets' => ['Fresh vegetables just arrived 🥬', 'Delivery slots open for today', 'Closing early today'],
        'order' => ['offers', 'catalog', 'product_search', 'whatsapp_list', 'delivery', 'loyalty', 'hours', 'links', 'faq', 'reviews', 'gallery', 'contact'],
        'starter' => [
            ['title' => 'Sample: Basmati rice', 'description' => 'Aged long-grain rice.', 'price' => 120, 'tags' => ['in_stock', 'bestseller'], 'attrs' => ['unit' => '1 kg', 'brand' => 'House brand']],
        ],
    ],
    'freelancer' => [
        'labels' => ['catalog' => 'Packages & Listings', 'gallery' => 'Portfolio', 'booking' => 'Book a Consultation', 'testimonials' => 'Client Love', 'blog' => 'Projects & News'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'wedding', 'label' => 'Wedding'], ['value' => 'portrait', 'label' => 'Portrait'], ['value' => 'commercial', 'label' => 'Commercial'],
                    ['value' => 'for_sale', 'label' => 'For sale'], ['value' => 'for_rent', 'label' => 'For rent'], ['value' => 'sold', 'label' => 'Sold'], ['value' => 'featured', 'label' => 'Featured']],
                'extra' => [
                    ['name' => 'deliverables', 'type' => 'text', 'label' => 'Deliverables / details (e.g. 200 edited photos, 2 BHK)', 'max' => 120],
                    ['name' => 'area', 'type' => 'text', 'label' => 'Area / size (e.g. 1,200 sq ft) — property listings', 'max' => 40],
                    ['name' => 'location', 'type' => 'text', 'label' => 'Location (property listings)', 'max' => 80],
                ],
            ],
        ],
        'booking' => ['mode' => 'appointment', 'cta' => 'Request a consultation'],
        'live_presets' => ['Taking bookings for next month', 'Fully booked this week', 'New listing just added'],
        'order' => ['gallery', 'property_listings', 'case_study', 'catalog', 'testimonials', 'booking', 'blog', 'reviews', 'leads', 'faq', 'links', 'contact'],
        'starter' => [
            ['title' => 'Sample: Wedding day coverage', 'description' => 'Full-day photography with an online gallery.', 'price' => 45000, 'tags' => ['wedding'], 'attrs' => ['deliverables' => '400 edited photos, highlight film']],
        ],
    ],
    'community' => [
        'labels' => ['catalog' => 'Programmes & Services', 'events' => 'Events & Festivals', 'payments' => 'Donate', 'blog' => 'Announcements', 'leads' => 'Volunteer With Us', 'sponsors' => 'Supporters'],
        'fields' => [
            'catalog_items' => [
                'tags' => [['value' => 'free', 'label' => 'Free'], ['value' => 'daily', 'label' => 'Daily'], ['value' => 'weekly', 'label' => 'Weekly'], ['value' => 'volunteers_needed', 'label' => 'Volunteers needed']],
                'extra' => [['name' => 'timing', 'type' => 'text', 'label' => 'Timing (e.g. Daily 6 AM & 7 PM)', 'max' => 80]],
            ],
            'events' => [
                'extra' => [['name' => 'impact', 'type' => 'text', 'label' => 'Impact (e.g. 500 meals served)', 'max' => 80]],
            ],
        ],
        'booking' => ['mode' => 'appointment', 'cta' => 'Request a booking (puja, hall, visit)'],
        'live_presets' => ['Aarti in progress', 'Food distribution happening now', 'Volunteers needed today'],
        'order' => ['blog', 'events', 'catalog', 'donation', 'volunteer_signup', 'payments', 'leads', 'gallery', 'sponsors', 'hours', 'faq', 'contact'],
        'starter' => [
            ['title' => 'Sample: Evening aarti', 'description' => 'Open to all.', 'price' => null, 'tags' => ['free', 'daily'], 'attrs' => ['timing' => 'Daily 7 PM']],
        ],
    ],
];
