<?php
/**
 * Plugin Name: LCGF — Indicizzazione (Google)
 * Description: Corregge ciò che Search Console segnalava a dicembre 2026: negozi EN/DE/FR vuoti,
 *   carrello/cassa/account esteri indicizzabili, prodotti nascosti in 404, titoli e descrizioni
 *   mancanti o in italiano nelle altre lingue, link di acquisto rapido scansionati.
 *   Per annullare basta togliere il file (i titoli di prima sono nel meta `_lcgf_titolo_prima`).
 *
 * @author EMC Digital Solutions
 */

if (!defined('ABSPATH')) exit;

define('LCGF_SEO_VER', '2026-12-30-2');

function lcgf_seo_lang() {
    $l = function_exists('pll_current_language') ? pll_current_language('slug') : '';
    return $l ? $l : 'it';
}

function lcgf_seo_pick($map) {
    $l = lcgf_seo_lang();
    return isset($map[$l]) ? $map[$l] : $map['it'];
}

/** ID di una pagina WooCommerce in tutte le lingue: array('it' => 6, 'en' => 102, …). */
function lcgf_seo_wc_ids($page) {
    static $memo = array();
    if (isset($memo[$page])) return $memo[$page];
    if (!function_exists('wc_get_page_id') || !function_exists('pll_get_post_translations')) return array();
    $id = (int) wc_get_page_id($page);
    if ($id <= 0) return array();
    $tr = pll_get_post_translations($id);
    return $memo[$page] = array_map('intval', $tr ? $tr : array('it' => $id));
}

/* =========================================================================
 * 1) Negozio nelle altre lingue: quello vero è /en/negozio/, le pagine
 *    /en/shop/, /de/shop-2/ e /fr/boutique/ sono vuote.
 * ====================================================================== */
function lcgf_seo_shop_url($lang) {
    if (!function_exists('pll_home_url') || !function_exists('wc_get_page_id')) return '';
    $uri = get_page_uri((int) wc_get_page_id('shop'));
    return $uri ? trailingslashit(pll_home_url($lang)) . trailingslashit($uri) : '';
}

add_filter('page_link', function ($link, $id) {
    if (is_admin() && !wp_doing_ajax()) return $link;
    $lang = array_search((int) $id, lcgf_seo_wc_ids('shop'), true);
    if (!$lang) return $link;
    if ($lang === 'it') $lang = lcgf_seo_lang(); // i pulsanti usano sempre la pagina italiana
    if ($lang === 'it') return $link;
    $url = lcgf_seo_shop_url($lang);
    return $url ? $url : $link;
}, 50, 2);

add_action('template_redirect', function () {
    $lang = is_page() ? array_search((int) get_queried_object_id(), lcgf_seo_wc_ids('shop'), true) : false;
    if (!$lang || $lang === 'it') return;
    $url = lcgf_seo_shop_url($lang);
    if (!$url) return;
    if (!empty($_SERVER['QUERY_STRING'])) $url .= '?' . $_SERVER['QUERY_STRING'];
    wp_safe_redirect($url, 301);
    exit;
}, 0);

function lcgf_seo_shop_self($url) {
    if (!function_exists('is_shop') || !is_shop() || is_search()) return $url;
    $own = lcgf_seo_shop_url(lcgf_seo_lang());
    return $own ? $own : $url;
}
add_filter('wpseo_canonical', 'lcgf_seo_shop_self', 50);
add_filter('wpseo_opengraph_url', 'lcgf_seo_shop_self', 50);

/* =========================================================================
 * 2) Prodotti e categorie nascosti: chi arriva da Google va al catalogo.
 *    302 perché possono tornare in vendita.
 * ====================================================================== */
add_action('template_redirect', function () {
    // Categoria rimasta senza prodotti in vendita: per Google è una pagina vuota ("soft 404").
    if (function_exists('is_product_category') && is_product_category()) {
        global $wp_query;
        $url = (int) $wp_query->found_posts === 0 ? lcgf_seo_shop_url(lcgf_seo_lang()) : '';
        if ($url) { wp_safe_redirect($url, 302); exit; }
        return;
    }
    if (!is_404()) return;
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (!preg_match('~^(?:(en|de|fr)/)?(prodotto|categoria-prodotto)/(?:[^/]+/)*([^/]+)$~', $path, $m)) return;
    global $wpdb;
    $slug = sanitize_title($m[3]);
    // Prodotti cancellati del tutto (non sono più nel database), dall'elenco 404 di Search Console del 30/12/2026.
    $tolti = array('cheesecake', 'cheesecake-4', 'pan-focaccia', 'focaccia-bread', 'focaccia-brot', 'bruschetta', 'bruschetta-3',
        'sandwich-bread', 'kastenbrot', 'fruit-tart', 'obstkuchen', 'chapelure', 'gressins', 'grissini-2', 'tiramisu-3');
    if ($m[2] === 'prodotto') {
        $ok = in_array($slug, $tolti, true) ? 1 : $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('draft', 'private', 'trash')
             AND post_name IN (%s, %s) LIMIT 1", $slug, $slug . '__trashed'));
    } else {
        $ok = $wpdb->get_var($wpdb->prepare(
            "SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id
             WHERE x.taxonomy = 'product_cat' AND t.slug = %s LIMIT 1", $slug));
    }
    if (!$ok) return;
    $url = lcgf_seo_shop_url($m[1] !== '' ? $m[1] : 'it');
    if (!$url) return;
    wp_safe_redirect($url, 302);
    exit;
}, 0);

/* =========================================================================
 * 3) Carrello, cassa e account: fuori da Google in tutte le lingue
 * ====================================================================== */
function lcgf_seo_private_ids() {
    return array_merge(
        array_values(lcgf_seo_wc_ids('cart')),
        array_values(lcgf_seo_wc_ids('checkout')),
        array_values(lcgf_seo_wc_ids('myaccount'))
    );
}

add_filter('wpseo_robots', function ($robots) {
    $ids = lcgf_seo_private_ids();
    return ($ids && is_page($ids)) ? 'noindex, follow' : $robots;
}, 50);

add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($ids) {
    $shop = lcgf_seo_wc_ids('shop');
    unset($shop['it']);
    return array_merge((array) $ids, lcgf_seo_private_ids(), array_values($shop));
});

add_filter('wpseo_sitemap_page_content', function ($xml) {
    foreach (lcgf_seo_wc_ids('shop') as $lang => $id) {
        $url = $lang === 'it' ? '' : lcgf_seo_shop_url($lang);
        if ($url) $xml .= "\t<url>\n\t\t<loc>" . esc_url($url) . "</loc>\n\t</url>\n";
    }
    return $xml;
});

/* =========================================================================
 * 4) Link di acquisto rapido (?checkout-link=…): ogni visita di Google creava
 *    un nuovo /pagamento/?session=…
 * ====================================================================== */
add_filter('woocommerce_structured_data_product', function ($data) {
    unset($data['potentialAction']);
    if (!empty($data['offers']) && is_array($data['offers'])) {
        foreach ($data['offers'] as $k => $o) {
            if (is_array($o)) unset($data['offers'][$k]['checkoutPageURLTemplate']);
        }
    }
    if (empty($data['brand'])) $data['brand'] = array('@type' => 'Brand', 'name' => 'La Compagnia del Gluten Free');
    return $data;
}, 999);

add_filter('robots_txt', function ($out, $public) {
    if (!$public) return $out;
    return rtrim($out) . "\n\nUser-agent: *\nDisallow: /*?checkout-link=\nDisallow: /*&checkout-link=\n";
}, 20, 2);

// Feed dei commenti e dei singoli prodotti: contenuti doppi, non servono ai visitatori.
add_action('init', function () { remove_action('wp_head', 'feed_links_extra', 3); });
add_filter('feed_links_show_comments_feed', '__return_false');

/* =========================================================================
 * 5) Lingua di riserva per i motori: x-default
 * ====================================================================== */
add_filter('pll_rel_hreflang_attributes', function ($h) {
    if (!is_array($h) || count($h) < 2 || isset($h['x-default'])) return $h;
    if (is_front_page() && isset($h['it'])) $h['x-default'] = $h['it']; // "/" sceglie da sola la lingua
    elseif (isset($h['en'])) $h['x-default'] = $h['en'];
    return $h;
}, 50);

/* =========================================================================
 * 6) Titoli e descrizioni nella lingua della pagina
 * ====================================================================== */
function lcgf_seo_title($title) {
    if (is_search() || is_404()) return $title;
    if (is_front_page()) return lcgf_seo_pick(array(
        'it' => 'La Compagnia del Gluten Free | Basi pizza, pinsa e pane senza glutine',
        'en' => 'La Compagnia del Gluten Free | Gluten-free pizza bases, pinsa and bread',
        'de' => 'La Compagnia del Gluten Free | Glutenfreie Pizzaböden, Pinsa und Brot',
        'fr' => 'La Compagnia del Gluten Free | Bases pizza, pinsa et pains sans gluten',
    ));
    if (function_exists('is_shop') && is_shop()) return lcgf_seo_pick(array(
        'it' => 'Basi pizza, pinsa e pane senza glutine a cartoni | Catalogo',
        'en' => 'Gluten-free pizza bases, pinsa and bread by the carton | Shop',
        'de' => 'Glutenfreie Pizzaböden, Pinsa und Brot im Karton | Shop',
        'fr' => 'Bases pizza, pinsa et pains sans gluten au carton | Boutique',
    ));
    if (is_post_type_archive('lcgf_evento')) return lcgf_seo_pick(array(
        'it' => 'Novità ed eventi senza glutine | La Compagnia del Gluten Free',
        'en' => 'Gluten-free news and events | La Compagnia del Gluten Free',
        'de' => 'Glutenfreie Neuigkeiten und Events | La Compagnia del Gluten Free',
        'fr' => 'Actualités et événements sans gluten | La Compagnia del Gluten Free',
    ));
    return $title;
}
add_filter('wpseo_title', 'lcgf_seo_title', 50);
add_filter('wpseo_opengraph_title', 'lcgf_seo_title', 50);

function lcgf_seo_desc($desc) {
    if (function_exists('is_product_category') && is_product_category()) {
        $t = get_queried_object();
        if ($t && !empty($t->description)) return $desc;
        return html_entity_decode(single_term_title('', false), ENT_QUOTES, 'UTF-8') . lcgf_seo_pick(array(
            'it' => ' senza glutine e senza lattosio, a cartoni per pizzerie, ristoranti e bar. Laboratorio dedicato, accreditati AIC, spedizione gratuita da 4 cartoni.',
            'en' => ' without gluten or lactose, by the carton for pizzerias, restaurants and bars. Dedicated bakery, AIC accredited, free shipping from 4 cartons.',
            'de' => ' ohne Gluten und Laktose, im Karton für Pizzerien, Restaurants und Bars. Eigene Backstube, AIC-akkreditiert, kostenloser Versand ab 4 Kartons.',
            'fr' => ' sans gluten ni lactose, au carton pour pizzerias, restaurants et bars. Laboratoire dédié, accrédité AIC, livraison gratuite dès 4 cartons.',
        ));
    }
    if ($desc) return $desc;
    if (is_post_type_archive('lcgf_evento')) return lcgf_seo_pick(array(
        'it' => 'Fiere, sagre e novità de La Compagnia del Gluten Free: dove assaggiare pizza, pinsa e pane senza glutine e senza lattosio.',
        'en' => 'Fairs, festivals and news from La Compagnia del Gluten Free: where to taste gluten-free and lactose-free pizza, pinsa and bread.',
        'de' => 'Messen, Feste und Neuigkeiten von La Compagnia del Gluten Free: wo Sie gluten- und laktosefreie Pizza, Pinsa und Brot probieren können.',
        'fr' => 'Salons, fêtes et actualités de La Compagnia del Gluten Free : où goûter pizza, pinsa et pain sans gluten et sans lactose.',
    ));
    if (is_singular('lcgf_evento')) {
        $p = get_queried_object();
        $s = has_excerpt($p) ? $p->post_excerpt : strip_shortcodes($p->post_content);
        return wp_trim_words(wp_strip_all_tags($s), 24, '…');
    }
    if (!is_page()) return $desc;
    $id = (int) get_queried_object_id();
    if (function_exists('pll_get_post')) { $it = (int) pll_get_post($id, 'it'); if ($it) $id = $it; }
    $pagine = array(
        28 => array(
            'it' => 'Chi siamo: laboratorio artigianale di Ravanusa, in Sicilia, dedicato solo a prodotti senza glutine e senza lattosio. Accreditati AIC.',
            'en' => 'About us: an artisan bakery in Ravanusa, Sicily, dedicated exclusively to gluten-free and lactose-free products. AIC accredited.',
            'de' => 'Über uns: handwerkliche Backstube in Ravanusa, Sizilien, ausschließlich für gluten- und laktosefreie Produkte. AIC-akkreditiert.',
            'fr' => 'Qui sommes-nous : laboratoire artisanal à Ravanusa, en Sicile, dédié uniquement aux produits sans gluten et sans lactose. Accrédité AIC.',
        ),
        29 => array(
            'it' => 'Contatta La Compagnia del Gluten Free per ordini, preventivi e forniture di prodotti senza glutine: WhatsApp, email e modulo di contatto.',
            'en' => 'Contact La Compagnia del Gluten Free for orders, quotes and gluten-free supplies: WhatsApp, email and contact form.',
            'de' => 'Kontaktieren Sie La Compagnia del Gluten Free für Bestellungen, Angebote und glutenfreie Lieferungen: WhatsApp, E-Mail und Kontaktformular.',
            'fr' => 'Contactez La Compagnia del Gluten Free pour vos commandes, devis et fournitures sans gluten : WhatsApp, e-mail et formulaire de contact.',
        ),
        30 => array(
            'it' => 'Spedizioni in Italia, Germania e Malta: trasporto 15 € da 1 a 3 cartoni, gratuito da 4 cartoni nello stesso ordine. Tempi, zone e resi.',
            'en' => 'Shipping to Italy, Germany and Malta: €15 for 1 to 3 cartons, free from 4 cartons in the same order. Times, zones and returns.',
            'de' => 'Versand nach Italien, Deutschland und Malta: 15 € für 1 bis 3 Kartons, kostenlos ab 4 Kartons pro Bestellung. Zeiten, Gebiete, Rückgabe.',
            'fr' => 'Livraison en Italie, en Allemagne et à Malte : 15 € de 1 à 3 cartons, gratuite dès 4 cartons par commande. Délais, zones et retours.',
        ),
        35 => array(
            'it' => 'Domande frequenti su prodotti senza glutine, ordini, pagamenti e spedizioni de La Compagnia del Gluten Free.',
            'en' => 'Frequently asked questions about gluten-free products, orders, payments and shipping at La Compagnia del Gluten Free.',
            'de' => 'Häufige Fragen zu glutenfreien Produkten, Bestellungen, Zahlung und Versand bei La Compagnia del Gluten Free.',
            'fr' => 'Questions fréquentes sur les produits sans gluten, les commandes, les paiements et la livraison de La Compagnia del Gluten Free.',
        ),
        196 => array(
            'it' => 'L’ABC della dieta senza glutine: una guida semplice agli alimenti per chi è celiaco, a cura de La Compagnia del Gluten Free.',
            'en' => 'The ABC of the gluten-free diet: a simple guide to food for people with coeliac disease, by La Compagnia del Gluten Free.',
            'de' => 'Das ABC der glutenfreien Ernährung: ein einfacher Lebensmittel-Leitfaden bei Zöliakie, von La Compagnia del Gluten Free.',
            'fr' => 'L’ABC du régime sans gluten : un guide simple des aliments pour les personnes cœliaques, par La Compagnia del Gluten Free.',
        ),
    );
    return isset($pagine[$id]) ? lcgf_seo_pick($pagine[$id]) : $desc;
}
add_filter('wpseo_metadesc', 'lcgf_seo_desc', 60);
add_filter('wpseo_opengraph_desc', 'lcgf_seo_desc', 60);

/* =========================================================================
 * 7) Una volta sola: titoli di pagina che contenevano l'intero testo
 *    (difetto della traduzione automatica), poi svuota la cache.
 * ====================================================================== */
add_action('init', function () {
    if (get_option('lcgf_seo_ver') === LCGF_SEO_VER) return;
    update_option('lcgf_seo_ver', LCGF_SEO_VER);
    global $wpdb;
    $titoli = array(
        78 => 'Cookie Policy',
        79 => 'Cookie-Richtlinie',
        82 => 'Widerrufsrecht',
        96 => 'Shipping and Returns',
        97 => 'Versand und Rücksendungen',
    );
    $idx = $wpdb->prefix . 'yoast_indexable';
    $has = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($idx))) === $idx;
    foreach ($titoli as $id => $nuovo) {
        $prima = (string) $wpdb->get_var($wpdb->prepare("SELECT post_title FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'page'", $id));
        if (strpos($prima, '<!-- wp:') === false) continue;
        update_post_meta($id, '_lcgf_titolo_prima', wp_slash($prima));
        $wpdb->update($wpdb->posts, array('post_title' => $nuovo), array('ID' => $id));
        if ($has) $wpdb->update($idx, array('breadcrumb_title' => $nuovo), array('object_id' => $id, 'object_type' => 'post'));
        clean_post_cache($id);
    }
    do_action('cache_enabler_clear_complete_cache');
}, 99);
