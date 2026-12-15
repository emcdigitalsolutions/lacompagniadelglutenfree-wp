<?php
/**
 * Plugin Name: LCGF — Vendita a cartoni (per tutti)
 * Description: Il sito vende SOLO a cartoni, a tutti i clienti, senza distinzione
 *   tra privati e rivenditori (richiesta cliente 3/12/2026, sostituisce l'area
 *   rivenditori del 23/11/2026). Pensato per pizzerie, ristoranti e bar.
 *   - Griglia prodotti con scelta cartoni e aggiunta al carrello senza cambiare
 *     pagina, in home (subito sotto il titolo) e su /negozio/ e categorie.
 *   - Ogni riga di carrello di un prodotto a listino È in cartoni: la quantità è
 *     il numero di cartoni e il prezzo segue il listino a fasce (1–3 / 4–6 / 7–9).
 *     10+ cartoni → preventivo (max 9 a riga).
 *   - Listino IVA ESCLUSA; il negozio lavora IVA inclusa, quindi in carrello si
 *     aggiunge l'IVA del prodotto (reverse charge UE gestito da lcgf-eu-vat.php).
 *   - Spedizione (richiesta cliente 16/12/2026, per non andare in contrasto con i
 *     grossisti): GRATUITA da 4 cartoni in su nello stesso ordine (anche prodotti
 *     diversi); da 1 a 3 cartoni trasporto fisso di 15 € (oltre a prezzo + IVA).
 *     Barra fissa "Completa l'ordine" che porta al pagamento.
 *   - Partita IVA facoltativa (campo di lcgf-eu-vat.php).
 *
 * Per aggiungere un prodotto quando arriva: riga in lcgf_ct_listino() (slug IT)
 * + slug in lcgf_launch_active_it_slugs() (lcgf-launch.php), poi bump delle
 * costanti LCGF_CT_SETUP_VER e LCGF_LAUNCH_VER.
 *
 * @author EMC Digital Solutions
 */

if (!defined('ABSPATH')) exit;

define('LCGF_CT_MAX', 9);                       // cartoni max per prodotto, oltre → preventivo
define('LCGF_CT_SETUP_VER', '2026-12-03-1');    // once-run prezzi + pulizia pagine rivenditori
define('LCGF_CT_SHIP_FREE_FROM', 4);            // cartoni nell'ordine da cui la spedizione è gratuita
define('LCGF_CT_SHIP_COST', 15.00);             // trasporto fisso sotto la soglia (€, finale)

/* =========================================================================
 * Listino (prezzo per pezzo / confezione, IVA esclusa) — chiave = slug IT
 * ====================================================================== */
function lcgf_ct_listino() {
    return array(
        'base-pizza'       => array('pcs' => 12, 'unit' => 'pz',   'prices' => array(4.15, 4.00, 3.85)),
        'pinsa-romana'     => array('pcs' => 15, 'unit' => 'pz',   'prices' => array(4.15, 4.00, 3.85)),
        'focaccia-rotonda' => array('pcs' => 15, 'unit' => 'pz',   'prices' => array(3.10, 2.80, 2.60)),
        'pane-filoncino'   => array('pcs' => 12, 'unit' => 'conf', 'prices' => array(3.40, 3.10, 2.80)),
        'pane-rosetta'     => array('pcs' => 12, 'unit' => 'conf', 'prices' => array(3.40, 3.10, 2.80)),
        // Non in vendita ora (prodotto nascosto), prezzo già pronto per quando torna:
        'cornetto-vuoto'   => array('pcs' => 10, 'unit' => 'pz',   'prices' => array(2.80, 2.65, 2.50)),
    );
}

function lcgf_ct_tier($cartoni) {
    $c = (int) $cartoni;
    if ($c <= 3) return 0;
    if ($c <= 6) return 1;
    return 2;
}
function lcgf_ct_tier_label($i) {
    $m = array('1 – 3', '4 – 6', '7 – 9');
    return $m[$i];
}

function lcgf_ct_it_slug($product_id) {
    $id = (int) $product_id;
    if (function_exists('pll_get_post')) {
        $it = pll_get_post($id, 'it');
        if ($it) $id = (int) $it;
    }
    $p = get_post($id);
    return $p ? $p->post_name : '';
}

/** Riga di listino del prodotto (accetta ID o oggetto, gestisce variazioni) o null. */
function lcgf_ct_row($product) {
    $id = is_object($product) ? ($product->get_parent_id() ?: $product->get_id()) : (int) $product;
    if (!$id) return null;
    static $cache = array();
    if (!array_key_exists($id, $cache)) {
        $l = lcgf_ct_listino();
        $s = lcgf_ct_it_slug($id);
        $cache[$id] = isset($l[$s]) ? $l[$s] : null;
    }
    return $cache[$id];
}

/** ID del prodotto nella lingua corrente, dato lo slug IT. */
function lcgf_ct_product_id($it_slug) {
    $p = get_page_by_path($it_slug, OBJECT, 'product');
    if (!$p) return 0;
    $id = (int) $p->ID;
    if (function_exists('pll_get_post')) {
        $tr = pll_get_post($id);
        if ($tr) $id = (int) $tr;
    }
    return $id;
}

/** Aliquota IVA (%) della classe fiscale del prodotto, sede del negozio. */
function lcgf_ct_vat_rate($product) {
    if (!wc_tax_enabled() || !class_exists('WC_Tax')) return 0.0;
    $rates = WC_Tax::get_base_tax_rates($product->get_tax_class('unfiltered'));
    $tot = 0.0;
    foreach ($rates as $r) $tot += (float) $r['rate'];
    return $tot;
}

/** Prezzi a cartone IVA esclusa per le 3 fasce. */
function lcgf_ct_carton_prices($row) {
    $out = array();
    foreach ($row['prices'] as $i => $u) $out[$i] = round($u * $row['pcs'], 2);
    return $out;
}

function lcgf_ct_money($v) {
    return number_format((float) $v, 2, ',', '.') . ' €';
}

/* =========================================================================
 * Testi IT/EN/DE/FR
 * ====================================================================== */
function lcgf_ct_lang() {
    $l = function_exists('pll_current_language') ? pll_current_language('slug') : 'it';
    return in_array($l, array('it', 'en', 'de', 'fr'), true) ? $l : 'it';
}
function lcgf_ct_s($key) {
    static $S = null;
    if ($S === null) $S = array(
        'nav'       => array('it' => 'Ordina', 'en' => 'Order', 'de' => 'Bestellen', 'fr' => 'Commander'),
        'lead'      => array(
            'it' => 'Scegli quanti cartoni ti servono e ordina in un minuto: più cartoni ordini, meno paghi. Spedizione gratuita da 4 cartoni.',
            'en' => 'Choose how many cartons you need and order in a minute: the more cartons, the lower the price. Free shipping from 4 cartons.',
            'de' => 'Wählen Sie die Anzahl der Kartons und bestellen Sie in einer Minute: je mehr Kartons, desto günstiger. Kostenloser Versand ab 4 Kartons.',
            'fr' => 'Choisissez le nombre de cartons et commandez en une minute : plus vous commandez, moins vous payez. Livraison gratuite dès 4 cartons.'),
        // Hero della home (sostituiscono hero_lead / "13+ prodotti" del tema)
        'hero_lead' => array(
            'it' => 'Pinsa romana, focaccia, basi pizza e pane: il nostro panificato nasce in un laboratorio dedicato, privo di contaminazioni, completamente senza glutine e senza lattosio. Si ordina a cartoni, con spedizione gratuita da 4 cartoni.',
            'en' => 'Roman pinsa, focaccia, pizza bases and bread: our bakery products are made in a dedicated, contamination-free lab, completely gluten-free and lactose-free. Order by the carton, with free shipping from 4 cartons.',
            'de' => 'Pinsa Romana, Focaccia, Pizzaböden und Brot: Unsere Backwaren entstehen in einer eigenen, kontaminationsfreien Backstube, vollständig gluten- und laktosefrei. Bestellung im Karton, kostenloser Versand ab 4 Kartons.',
            'fr' => 'Pinsa romaine, focaccia, bases pizza et pains : nos produits sont fabriqués dans un laboratoire dédié, sans contamination, entièrement sans gluten et sans lactose. Commande au carton, livraison gratuite dès 4 cartons.'),
        'stat_lab'  => array('it' => 'Laboratorio senza glutine', 'en' => 'Gluten-free bakery', 'de' => 'Glutenfreie Backstube', 'fr' => 'Laboratoire sans gluten'),
        'shop_h1'   => array('it' => 'Ordina a cartoni', 'en' => 'Order by the carton', 'de' => 'Im Karton bestellen', 'fr' => 'Commander au carton'),
        'shop_eye'  => array('it' => 'Senza glutine e senza lattosio', 'en' => 'Gluten-free and lactose-free', 'de' => 'Glutenfrei und laktosefrei', 'fr' => 'Sans gluten et sans lactose'),
        'b_gf'      => array('it' => 'Senza glutine e senza lattosio', 'en' => 'Gluten-free & lactose-free', 'de' => 'Gluten- & laktosefrei', 'fr' => 'Sans gluten ni lactose'),
        'b_ship'    => array('it' => 'Spedizione gratuita da 4 cartoni', 'en' => 'Free shipping from 4 cartons', 'de' => 'Kostenloser Versand ab 4 Kartons', 'fr' => 'Livraison gratuite dès 4 cartons'),
        'ship_note' => array(
            'it' => 'Trasporto 15 € da 1 a 3 cartoni · spedizione gratuita da 4 cartoni, anche di prodotti diversi',
            'en' => 'Shipping €15 for 1 to 3 cartons · free shipping from 4 cartons, even of different products',
            'de' => 'Versand 15 € bei 1 bis 3 Kartons · kostenloser Versand ab 4 Kartons, auch gemischt',
            'fr' => 'Transport 15 € de 1 à 3 cartons · livraison gratuite dès 4 cartons, même de produits différents'),
        'b_tier'    => array('it' => 'Più cartoni, meno paghi', 'en' => 'More cartons, lower price', 'de' => 'Mehr Kartons, günstigerer Preis', 'fr' => 'Plus de cartons, prix plus bas'),
        'b_aic'     => array('it' => 'Laboratorio dedicato · AIC', 'en' => 'Dedicated bakery · AIC', 'de' => 'Eigene Backstube · AIC', 'fr' => 'Laboratoire dédié · AIC'),
        'carton'    => array('it' => 'Cartone da %s', 'en' => 'Carton of %s', 'de' => 'Karton mit %s', 'fr' => 'Carton de %s'),
        'u_pz'      => array('it' => '%d pezzi', 'en' => '%d pieces', 'de' => '%d Stück', 'fr' => '%d pièces'),
        'u_conf'    => array('it' => '%d confezioni da 2', 'en' => '%d packs of 2', 'de' => '%d Packungen à 2', 'fr' => '%d paquets de 2'),
        'th_cart'   => array('it' => 'Cartoni', 'en' => 'Cartons', 'de' => 'Kartons', 'fr' => 'Cartons'),
        'th_pz'     => array('it' => 'Al pezzo', 'en' => 'Per piece', 'de' => 'Pro Stück', 'fr' => 'La pièce'),
        'th_conf'   => array('it' => 'A confezione', 'en' => 'Per pack', 'de' => 'Pro Packung', 'fr' => 'Le paquet'),
        'th_tot'    => array('it' => 'A cartone', 'en' => 'Per carton', 'de' => 'Pro Karton', 'fr' => 'Le carton'),
        'plusvat'   => array('it' => '+ IVA', 'en' => '+ VAT', 'de' => 'zzgl. MwSt.', 'fr' => 'HT'),
        'prices_vat'=> array('it' => 'Prezzi IVA esclusa', 'en' => 'Prices excluding VAT', 'de' => 'Preise zzgl. MwSt.', 'fr' => 'Prix hors TVA'),
        'inclvat'   => array('it' => 'IVA incl.', 'en' => 'incl. VAT', 'de' => 'inkl. MwSt.', 'fr' => 'TTC'),
        'per_carton'=> array('it' => 'a cartone', 'en' => 'per carton', 'de' => 'pro Karton', 'fr' => 'le carton'),
        'quote'     => array('it' => 'Richiedi un preventivo', 'en' => 'Request a quote', 'de' => 'Angebot anfordern', 'fr' => 'Demander un devis'),
        'qty'       => array('it' => 'Cartoni', 'en' => 'Cartons', 'de' => 'Kartons', 'fr' => 'Cartons'),
        'less'      => array('it' => 'Un cartone in meno', 'en' => 'One carton less', 'de' => 'Ein Karton weniger', 'fr' => 'Un carton de moins'),
        'more'      => array('it' => 'Un cartone in più', 'en' => 'One carton more', 'de' => 'Ein Karton mehr', 'fr' => 'Un carton de plus'),
        'add'       => array('it' => 'Aggiungi al carrello', 'en' => 'Add to cart', 'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier'),
        'added'     => array('it' => 'Aggiunto ✓', 'en' => 'Added ✓', 'de' => 'Hinzugefügt ✓', 'fr' => 'Ajouté ✓'),
        'adding'    => array('it' => 'Aggiungo…', 'en' => 'Adding…', 'de' => 'Wird hinzugefügt…', 'fr' => 'Ajout…'),
        'total'     => array('it' => 'Totale', 'en' => 'Total', 'de' => 'Gesamt', 'fr' => 'Total'),
        'more_q'    => array('it' => 'Ti servono 10 o più cartoni, o un assortimento su misura?', 'en' => 'Need 10 or more cartons, or a custom assortment?', 'de' => 'Sie brauchen 10 oder mehr Kartons oder ein individuelles Sortiment?', 'fr' => 'Besoin de 10 cartons ou plus, ou d’un assortiment sur mesure ?'),
        'more_a'    => array('it' => 'Scrivici: ti prepariamo un preventivo dedicato.', 'en' => 'Write to us: we will prepare a dedicated quote.', 'de' => 'Schreiben Sie uns: Wir erstellen Ihnen ein individuelles Angebot.', 'fr' => 'Écrivez-nous : nous vous préparerons un devis dédié.'),
        'wa'        => array('it' => 'Scrivici su WhatsApp', 'en' => 'Message us on WhatsApp', 'de' => 'Schreiben Sie uns auf WhatsApp', 'fr' => 'Écrivez-nous sur WhatsApp'),
        'bar_n1'    => array('it' => '%d cartone nel carrello', 'en' => '%d carton in your cart', 'de' => '%d Karton im Warenkorb', 'fr' => '%d carton dans le panier'),
        'bar_n'     => array('it' => '%d cartoni nel carrello', 'en' => '%d cartons in your cart', 'de' => '%d Kartons im Warenkorb', 'fr' => '%d cartons dans le panier'),
        'bar_free'  => array('it' => 'Spedizione gratuita', 'en' => 'Free shipping', 'de' => 'Kostenloser Versand', 'fr' => 'Livraison gratuite'),
        'bar_ship1' => array('it' => '+ trasporto 15 € · ancora %d cartone per la spedizione gratuita', 'en' => '+ €15 shipping · %d more carton for free shipping', 'de' => '+ 15 € Versand · noch %d Karton bis zum kostenlosen Versand', 'fr' => '+ transport 15 € · encore %d carton pour la livraison gratuite'),
        'bar_ship'  => array('it' => '+ trasporto 15 € · ancora %d cartoni per la spedizione gratuita', 'en' => '+ €15 shipping · %d more cartons for free shipping', 'de' => '+ 15 € Versand · noch %d Kartons bis zum kostenlosen Versand', 'fr' => '+ transport 15 € · encore %d cartons pour la livraison gratuite'),
        'bar_cta'   => array('it' => 'Completa l’ordine', 'en' => 'Complete your order', 'de' => 'Bestellung abschließen', 'fr' => 'Finaliser la commande'),
        'bar_cart'  => array('it' => 'Vedi carrello', 'en' => 'View cart', 'de' => 'Warenkorb', 'fr' => 'Voir le panier'),
        // Carrello / ordine
        'ci_format' => array('it' => 'Formato', 'en' => 'Format', 'de' => 'Format', 'fr' => 'Format'),
        'ci_list'   => array('it' => 'Prezzo', 'en' => 'Price', 'de' => 'Preis', 'fr' => 'Prix'),
        'ci_list_v' => array('it' => '%1$s + IVA %2$s (fascia %3$s cartoni)', 'en' => '%1$s + VAT %2$s (%3$s cartons tier)', 'de' => '%1$s zzgl. MwSt. %2$s (Staffel %3$s Kartons)', 'fr' => '%1$s HT %2$s (palier %3$s cartons)'),
        'per_pz'    => array('it' => 'al pezzo', 'en' => 'per piece', 'de' => 'pro Stück', 'fr' => 'la pièce'),
        'per_conf'  => array('it' => 'a confezione', 'en' => 'per pack', 'de' => 'pro Packung', 'fr' => 'le paquet'),
        'ship_label'=> array('it' => 'Spedizione gratuita', 'en' => 'Free shipping', 'de' => 'Kostenloser Versand', 'fr' => 'Livraison gratuite'),
        'ship_paid' => array('it' => 'Trasporto (da 1 a 3 cartoni)', 'en' => 'Shipping (1 to 3 cartons)', 'de' => 'Versand (1 bis 3 Kartons)', 'fr' => 'Transport (1 à 3 cartons)'),
        'err_max'   => array('it' => 'Massimo %d cartoni per prodotto: per quantità maggiori richiedi un preventivo.', 'en' => 'Maximum %d cartons per product: for larger quantities please request a quote.', 'de' => 'Maximal %d Kartons pro Produkt: Für größere Mengen fordern Sie bitte ein Angebot an.', 'fr' => 'Maximum %d cartons par produit : pour des quantités supérieures, demandez un devis.'),
        'err_na'    => array('it' => 'Questo prodotto non è al momento ordinabile.', 'en' => 'This product cannot be ordered at the moment.', 'de' => 'Dieses Produkt ist derzeit nicht bestellbar.', 'fr' => 'Ce produit n’est pas commandable pour le moment.'),
        'err_gen'   => array('it' => 'Non è stato possibile aggiungere il prodotto, riprova.', 'en' => 'The product could not be added, please try again.', 'de' => 'Das Produkt konnte nicht hinzugefügt werden, bitte erneut versuchen.', 'fr' => 'Impossible d’ajouter le produit, veuillez réessayer.'),
        'meta_home' => array(
            'it' => 'Basi pizza, pinsa romana, focaccia e pane senza glutine e senza lattosio a cartoni per pizzerie, ristoranti e bar. Prezzi a scaglioni, spedizione gratuita da 4 cartoni. Laboratorio dedicato, accreditati AIC.',
            'en' => 'Gluten-free and lactose-free pizza bases, Roman pinsa, focaccia and bread by the carton for pizzerias, restaurants and bars. Tiered prices, free shipping from 4 cartons. Dedicated bakery, AIC accredited.',
            'de' => 'Gluten- und laktosefreie Pizzaböden, Pinsa Romana, Focaccia und Brot im Karton für Pizzerien, Restaurants und Bars. Staffelpreise, kostenloser Versand ab 4 Kartons. Eigene Backstube, AIC-akkreditiert.',
            'fr' => 'Bases pizza, pinsa romaine, focaccia et pains sans gluten et sans lactose au carton pour pizzerias, restaurants et bars. Prix dégressifs, livraison gratuite dès 4 cartons. Laboratoire dédié, accrédité AIC.'),
    );
    $l = lcgf_ct_lang();
    return isset($S[$key][$l]) ? $S[$key][$l] : (isset($S[$key]['it']) ? $S[$key]['it'] : $key);
}

function lcgf_ct_content_label($row) {
    return sprintf(lcgf_ct_s($row['unit'] === 'conf' ? 'u_conf' : 'u_pz'), $row['pcs']);
}

function lcgf_ct_shop_url() {
    return function_exists('wc_get_page_id') ? get_permalink(wc_get_page_id('shop')) : home_url('/');
}

/* =========================================================================
 * Once-run: prezzi a cartone nel catalogo + ritiro delle pagine rivenditori
 * ====================================================================== */
function lcgf_ct_setup() {
    $log = array();
    // 1) Prezzo del prodotto = cartone fascia 1–3, IVA inclusa (coerente con
    //    schema, feed e ordinamento). Il carrello ricalcola comunque le fasce.
    foreach (lcgf_ct_listino() as $slug => $row) {
        $p = get_page_by_path($slug, OBJECT, 'product');
        if (!$p) { $log[] = "manca $slug"; continue; }
        $ids = array((int) $p->ID);
        if (function_exists('pll_get_post_translations')) {
            $ids = array_unique(array_merge($ids, array_map('intval', array_values(pll_get_post_translations($p->ID)))));
        }
        foreach ($ids as $id) {
            $prod = wc_get_product($id);
            if (!$prod) continue;
            $cp    = lcgf_ct_carton_prices($row);
            $gross = round($cp[0] * (1 + lcgf_ct_vat_rate($prod) / 100), 2);
            if (get_post_meta($id, '_lcgf_retail_price_old', true) === '') {
                update_post_meta($id, '_lcgf_retail_price_old', $prod->get_regular_price());
            }
            $prod->set_regular_price((string) $gross);
            $prod->set_sale_price('');
            $prod->save();
            $log[] = "$slug #$id = $gross";
        }
    }
    // 2) Pagine "Rivenditori" e novità "Nuovo catalogo per i rivenditori" → bozza
    //    (gli URL vecchi fanno 301 al catalogo, vedi sotto).
    $ids = get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'lang' => '',
        'meta_key' => '_lcgf_rv_page', 'meta_value' => '1'));
    $ids = array_merge($ids, get_posts(array('post_type' => 'lcgf_evento', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'lang' => '',
        'meta_key' => '_lcgf_import_key', 'meta_value' => 'catalogo-rivenditori-2026')));
    foreach ($ids as $id) {
        wp_update_post(array('ID' => $id, 'post_status' => 'draft'));
        $log[] = "bozza #$id";
    }
    if (function_exists('wc_delete_product_transients')) wc_delete_product_transients();
    return $log;
}

add_action('init', function () {
    if (!function_exists('wc_get_product')) return;
    if (get_option('lcgf_ct_setup_ver') === LCGF_CT_SETUP_VER) return;
    if (get_transient('lcgf_ct_setup_lock')) return;
    set_transient('lcgf_ct_setup_lock', 1, 120);
    $log = lcgf_ct_setup();
    update_option('lcgf_ct_setup_ver', LCGF_CT_SETUP_VER);
    update_option('lcgf_ct_setup_log', current_time('mysql') . "\n" . implode("\n", $log), false);
    delete_transient('lcgf_ct_setup_lock');
}, 40);

/* =========================================================================
 * 301 dei vecchi URL "rivenditori" verso il catalogo nella stessa lingua
 * ====================================================================== */
add_action('template_redirect', function () {
    if (!is_404()) return;
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    $seg  = explode('/', $path);
    $last = end($seg);
    $old  = array('rivenditori', 'resellers', 'haendler', 'revendeurs',
                  'nuovo-catalogo-rivenditori', 'new-reseller-catalog', 'neuer-haendlerkatalog', 'nouveau-catalogue-revendeurs');
    if (!in_array($last, $old, true)) return;
    $url  = lcgf_ct_shop_url();
    if (function_exists('pll_get_post') && in_array($seg[0], array('en', 'de', 'fr'), true)) {
        $tr = pll_get_post(wc_get_page_id('shop'), $seg[0]);
        if ($tr) $url = get_permalink($tr);
    }
    wp_safe_redirect($url, 301);
    exit;
}, 1);

/* =========================================================================
 * Prezzo mostrato: a cartone
 * ====================================================================== */
add_filter('woocommerce_get_price_html', function ($html, $product) {
    $row = lcgf_ct_row($product);
    if (!$row || is_admin()) return $html;
    $cp  = lcgf_ct_carton_prices($row);
    $vat = lcgf_ct_vat_rate($product);
    return '<span class="lcgf-ct-price"><strong>' . esc_html(lcgf_ct_money($cp[0])) . '</strong> '
        . esc_html(lcgf_ct_s('plusvat')) . ' <span class="lcgf-ct-per">' . esc_html(lcgf_ct_s('per_carton')) . '</span></span>'
        . '<small class="lcgf-ct-sub">' . esc_html(sprintf(lcgf_ct_s('carton'), lcgf_ct_content_label($row))) . ' · '
        . esc_html(lcgf_ct_money(round($cp[0] * (1 + $vat / 100), 2))) . ' ' . esc_html(lcgf_ct_s('inclvat')) . '</small>';
}, 20, 2);

/* =========================================================================
 * Carrello: ogni riga di un prodotto a listino è in cartoni
 * ====================================================================== */
add_action('woocommerce_before_calculate_totals', function ($cart) {
    if (!($cart instanceof WC_Cart)) return;
    foreach ($cart->get_cart() as $ci) {
        if (empty($ci['data'])) continue;
        $row = lcgf_ct_row($ci['product_id']);
        if (!$row) continue;
        $p   = $ci['data'];
        $q   = min((int) $ci['quantity'], LCGF_CT_MAX);
        $net = round($row['prices'][lcgf_ct_tier($q)] * $row['pcs'], 2);
        $p->set_price(wc_prices_include_tax() ? round($net * (1 + lcgf_ct_vat_rate($p) / 100), 2) : $net);
    }
}, 20);

function lcgf_ct_cartons_in_cart($product_id) {
    $n = 0;
    if (!function_exists('WC') || !WC()->cart) return 0;
    foreach (WC()->cart->get_cart() as $ci) if ((int) $ci['product_id'] === (int) $product_id) $n += (int) $ci['quantity'];
    return $n;
}

function lcgf_ct_cart_has_cartons() {
    if (!function_exists('WC') || !WC()->cart) return false;
    foreach (WC()->cart->get_cart() as $ci) if (lcgf_ct_row($ci['product_id'])) return true;
    return false;
}

/** Cartoni di prodotti a listino nell'ordine (tutti i prodotti insieme). */
function lcgf_ct_cartons_total() {
    $n = 0;
    if (!function_exists('WC') || !WC()->cart) return 0;
    foreach (WC()->cart->get_cart() as $ci) if (lcgf_ct_row($ci['product_id'])) $n += (int) $ci['quantity'];
    return $n;
}

/** Testo della spedizione per la barra, dato il numero di cartoni. */
function lcgf_ct_ship_text($n) {
    if ($n >= LCGF_CT_SHIP_FREE_FROM) return lcgf_ct_s('bar_free');
    $miss = LCGF_CT_SHIP_FREE_FROM - $n;
    return sprintf(lcgf_ct_s($miss === 1 ? 'bar_ship1' : 'bar_ship'), $miss);
}

/** Riepilogo per la barra: numero cartoni + totale IVA inclusa + spedizione. */
function lcgf_ct_cart_summary() {
    $n = 0; $tot = 0.0;
    if (function_exists('WC') && WC()->cart) {
        foreach (WC()->cart->get_cart() as $ci) $n += (int) $ci['quantity'];
        $tot = (float) WC()->cart->get_subtotal() + (float) WC()->cart->get_subtotal_tax();
    }
    $ct = lcgf_ct_cartons_total();
    return array(
        'count' => $n,
        'label' => sprintf(lcgf_ct_s($n === 1 ? 'bar_n1' : 'bar_n'), $n),
        'total' => lcgf_ct_money($tot) . ' ' . lcgf_ct_s('inclvat'),
        'ship'  => $ct ? lcgf_ct_ship_text($ct) : '',
        'free'  => $ct >= LCGF_CT_SHIP_FREE_FROM,
    );
}

// Righe descrittive nel carrello/checkout (classic + blocchi).
add_filter('woocommerce_get_item_data', function ($data, $ci) {
    $row = lcgf_ct_row($ci['product_id']);
    if (!$row) return $data;
    $t = lcgf_ct_tier((int) $ci['quantity']);
    $data[] = array('key' => lcgf_ct_s('ci_format'), 'value' => sprintf(lcgf_ct_s('carton'), lcgf_ct_content_label($row)));
    $data[] = array('key' => lcgf_ct_s('ci_list'), 'value' => sprintf(lcgf_ct_s('ci_list_v'),
        lcgf_ct_money($row['prices'][$t]), lcgf_ct_s($row['unit'] === 'conf' ? 'per_conf' : 'per_pz'), lcgf_ct_tier_label($t)));
    return $data;
}, 10, 2);

// Dati sulle righe d'ordine (admin, email, fattura) — sempre in italiano per lo staff.
add_action('woocommerce_checkout_create_order_line_item', function ($item, $key, $values) {
    $row = lcgf_ct_row($values['product_id']);
    if (!$row) return;
    $t = lcgf_ct_tier((int) $values['quantity']);
    $item->add_meta_data('Formato', 'Cartone da ' . sprintf($row['unit'] === 'conf' ? '%d confezioni da 2' : '%d pezzi', $row['pcs']), true);
    $item->add_meta_data('Prezzo listino', lcgf_ct_money($row['prices'][$t]) . ' + IVA ' . ($row['unit'] === 'conf' ? 'a confezione' : 'al pezzo') . ' (fascia ' . lcgf_ct_tier_label($t) . ' cartoni)', true);
    $item->add_meta_data('_lcgf_ct', 'yes', true);
}, 10, 3);

/* Massimo cartoni per prodotto (blocchi Store API + form classici + link add-to-cart). */
add_filter('woocommerce_store_api_product_quantity_maximum', function ($max, $product) {
    return lcgf_ct_row($product) ? min((int) $max ?: LCGF_CT_MAX, LCGF_CT_MAX) : $max;
}, 10, 2);
add_filter('woocommerce_quantity_input_max', function ($max, $product) {
    return ($product && lcgf_ct_row($product)) ? LCGF_CT_MAX : $max;
}, 10, 2);
add_filter('woocommerce_add_to_cart_validation', function ($ok, $product_id, $qty) {
    if (!$ok || !lcgf_ct_row($product_id)) return $ok;
    if (lcgf_ct_cartons_in_cart($product_id) + (int) $qty > LCGF_CT_MAX) {
        wc_add_notice(sprintf(lcgf_ct_s('err_max'), LCGF_CT_MAX), 'error');
        return false;
    }
    return $ok;
}, 10, 3);
add_action('woocommerce_check_cart_items', function () {
    if (!function_exists('WC') || !WC()->cart) return;
    foreach (WC()->cart->get_cart() as $ci) {
        if (lcgf_ct_row($ci['product_id']) && (int) $ci['quantity'] > LCGF_CT_MAX) {
            wc_add_notice(sprintf(lcgf_ct_s('err_max'), LCGF_CT_MAX), 'error');
            return;
        }
    }
});

/* =========================================================================
 * Aggiunta al carrello: AJAX (resta sulla pagina) + fallback senza JS
 * ====================================================================== */
function lcgf_ct_add($pid, $qty) {
    $product = wc_get_product($pid);
    if (!$product || !lcgf_ct_row($product) || !$product->is_purchasable() || !$product->is_in_stock()) {
        return new WP_Error('na', lcgf_ct_s('err_na'));
    }
    $qty = max(1, (int) $qty);
    if (lcgf_ct_cartons_in_cart($pid) + $qty > LCGF_CT_MAX) {
        return new WP_Error('max', sprintf(lcgf_ct_s('err_max'), LCGF_CT_MAX));
    }
    $key = WC()->cart->add_to_cart($pid, $qty);
    if (!$key) return new WP_Error('gen', lcgf_ct_s('err_gen'));
    return true;
}

add_action('wc_ajax_lcgf_ct_add', function () {
    if (isset($_POST['lang']) && function_exists('PLL') && in_array($_POST['lang'], array('it', 'en', 'de', 'fr'), true)) {
        $lang = PLL()->model->get_language(sanitize_key($_POST['lang']));
        if ($lang) PLL()->curlang = $lang;
    }
    $r = lcgf_ct_add(absint($_POST['product_id'] ?? 0), absint($_POST['qty'] ?? 1));
    if (is_wp_error($r)) {
        wc_clear_notices();
        wp_send_json_error(array('msg' => $r->get_error_message()));
    }
    wc_clear_notices();
    WC()->cart->calculate_totals();
    wp_send_json_success(lcgf_ct_cart_summary());
});

add_action('wp_loaded', function () {
    if (empty($_POST['lcgf_ct_add']) || !function_exists('WC')) return;
    if (is_null(WC()->cart) && function_exists('wc_load_cart')) wc_load_cart();
    $r = lcgf_ct_add(absint($_POST['lcgf_ct_add']), absint($_POST['qty'] ?? 1));
    if (is_wp_error($r)) {
        wc_add_notice($r->get_error_message(), 'error');
        wp_safe_redirect(wp_get_referer() ?: lcgf_ct_shop_url());
        exit;
    }
    wp_safe_redirect(wc_get_cart_url());
    exit;
}, 25);

/* =========================================================================
 * Spedizione degli ordini a cartoni (richiesta cliente 16/12/2026):
 * gratuita da LCGF_CT_SHIP_FREE_FROM cartoni nell'ordine, altrimenti trasporto
 * fisso LCGF_CT_SHIP_COST € (finale, senza IVA aggiunta).
 * Prio 120: dopo fasce peso (90), solo-ritiro (95) e gratis ≥ soglia (100).
 * ====================================================================== */
add_filter('woocommerce_package_rates', function ($rates) {
    if (!lcgf_ct_cart_has_cartons()) return $rates;
    if (function_exists('lcgf_cart_has_pickup_only') && lcgf_cart_has_pickup_only()) return $rates;
    $free = lcgf_ct_cartons_total() >= LCGF_CT_SHIP_FREE_FROM;
    $keep = null;
    $pref = $free ? array('free_shipping', 'flat_rate') : array('flat_rate', 'free_shipping');
    foreach ($pref as $m) {
        foreach ($rates as $id => $r) if ($m === $r->get_method_id()) { $keep = $id; break 2; }
    }
    if ($keep === null) $keep = array_key_first($rates);
    if ($keep === null) return $rates;
    $r = $rates[$keep];
    $r->set_cost($free ? 0 : LCGF_CT_SHIP_COST);
    $r->set_taxes(array());
    $r->set_label(lcgf_ct_s($free ? 'ship_label' : 'ship_paid'));
    return array($keep => $r);
}, 120);

/* =========================================================================
 * Componenti front-end
 * ====================================================================== */

/** Box d'acquisto (tabella fasce + scelta cartoni + bottone). */
function lcgf_ct_buy_box($product, $heading = '') {
    $row = lcgf_ct_row($product);
    if (!$row) return '';
    $pid  = $product->get_id();
    $cp   = lcgf_ct_carton_prices($row);
    $vat  = lcgf_ct_vat_rate($product);
    $per  = lcgf_ct_s($row['unit'] === 'conf' ? 'th_conf' : 'th_pz');
    $wa   = 'https://wa.me/393276999897?text=' . rawurlencode(lcgf_ct_s('quote') . ': ' . $product->get_name());
    $buyable = $product->is_purchasable() && $product->is_in_stock();
    ob_start(); ?>
    <div class="lcgf-ct-box" data-cartons="<?php echo esc_attr(wp_json_encode(array_values($cp))); ?>" data-vat="<?php echo esc_attr($vat); ?>">
      <?php echo $heading; ?>
      <p class="lcgf-ct-carton"><?php echo esc_html(sprintf(lcgf_ct_s('carton'), lcgf_ct_content_label($row))); ?></p>
      <table class="lcgf-ct-table">
        <thead><tr>
          <th><?php echo esc_html(lcgf_ct_s('th_cart')); ?></th>
          <th><?php echo esc_html($per); ?></th>
          <th><?php echo esc_html(lcgf_ct_s('th_tot')); ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($row['prices'] as $i => $u) : ?>
          <tr data-tier="<?php echo (int) $i; ?>"<?php echo $i === 0 ? ' class="is-active"' : ''; ?>>
            <td><?php echo esc_html(lcgf_ct_tier_label($i)); ?></td>
            <td><?php echo esc_html(lcgf_ct_money($u)); ?></td>
            <td><strong><?php echo esc_html(lcgf_ct_money($cp[$i])); ?></strong></td>
          </tr>
        <?php endforeach; ?>
          <tr class="is-quote"><td>10+</td><td colspan="2"><a href="<?php echo esc_url($wa); ?>" target="_blank" rel="noopener"><?php echo esc_html(lcgf_ct_s('quote')); ?> &rarr;</a></td></tr>
        </tbody>
      </table>
      <p class="lcgf-ct-note"><?php echo esc_html(lcgf_ct_s('prices_vat')); ?></p>
      <p class="lcgf-ct-ship"><?php echo esc_html(lcgf_ct_s('ship_note')); ?></p>
      <?php if ($buyable) : ?>
      <form class="lcgf-ct-form" method="post" action="<?php echo esc_url(lcgf_ct_shop_url()); ?>">
        <input type="hidden" name="lcgf_ct_add" value="<?php echo (int) $pid; ?>">
        <div class="lcgf-ct-row">
          <div class="lcgf-ct-step" role="group" aria-label="<?php echo esc_attr(lcgf_ct_s('qty')); ?>">
            <button type="button" class="lcgf-ct-minus" aria-label="<?php echo esc_attr(lcgf_ct_s('less')); ?>">&minus;</button>
            <input type="number" name="qty" value="1" min="1" max="<?php echo (int) LCGF_CT_MAX; ?>" inputmode="numeric" aria-label="<?php echo esc_attr(lcgf_ct_s('qty')); ?>">
            <button type="button" class="lcgf-ct-plus" aria-label="<?php echo esc_attr(lcgf_ct_s('more')); ?>">+</button>
          </div>
          <div class="lcgf-ct-total">
            <span><?php echo esc_html(lcgf_ct_s('total')); ?></span>
            <strong data-net><?php echo esc_html(lcgf_ct_money($cp[0])); ?></strong> <small><?php echo esc_html(lcgf_ct_s('plusvat')); ?></small>
            <small class="lcgf-ct-gross"><span data-gross><?php echo esc_html(lcgf_ct_money(round($cp[0] * (1 + $vat / 100), 2))); ?></span> <?php echo esc_html(lcgf_ct_s('inclvat')); ?></small>
          </div>
        </div>
        <button type="submit" class="btn lcgf-ct-add" data-pid="<?php echo (int) $pid; ?>"><?php echo esc_html(lcgf_ct_s('add')); ?></button>
        <p class="lcgf-ct-msg" role="status" aria-live="polite"></p>
      </form>
      <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/** Griglia di tutti i prodotti in vendita, con box d'acquisto. */
function lcgf_ct_grid() {
    $cards = array();
    foreach (lcgf_ct_listino() as $slug => $row) {
        $pid = lcgf_ct_product_id($slug);
        $product = $pid ? wc_get_product($pid) : null;
        if (!$product || $product->get_status() !== 'publish' || !$product->is_in_stock()) continue;
        $cards[] = $product;
    }
    if (!$cards) return;
    echo '<div class="lcgf-ct-grid">';
    foreach ($cards as $product) {
        $url = get_permalink($product->get_id());
        $h = '<h2 class="lcgf-ct-name"><a href="' . esc_url($url) . '">' . esc_html($product->get_name()) . '</a></h2>';
        echo '<article class="lcgf-ct-card">';
        echo '<a class="lcgf-ct-img" href="' . esc_url($url) . '">' . $product->get_image('woocommerce_thumbnail', array('loading' => 'lazy')) . '</a>';
        echo lcgf_ct_buy_box($product, $h);
        echo '</article>';
    }
    echo '</div>';
}

/** Box "10+ cartoni" sotto la griglia. */
function lcgf_ct_quote_box() {
    $contact = function_exists('lcgf_page_url') ? lcgf_page_url('contatti') : home_url('/contatti/');
    ?>
    <div class="lcgf-ct-quote">
      <div>
        <strong><?php echo esc_html(lcgf_ct_s('more_q')); ?></strong>
        <p><?php echo esc_html(lcgf_ct_s('more_a')); ?> <a href="<?php echo esc_url($contact); ?>"><?php echo esc_html(function_exists('lcgf_t') ? wp_strip_all_tags(lcgf_t('nav_contatti')) : 'Contatti'); ?></a></p>
      </div>
      <a class="btn btn-wheat" href="https://wa.me/393276999897?text=<?php echo rawurlencode(lcgf_ct_s('quote')); ?>" target="_blank" rel="noopener"><?php echo esc_html(lcgf_ct_s('wa')); ?></a>
    </div>
    <?php
}

/**
 * Griglia di vendita.
 * 'home' → solo griglia (sotto la hero della home, che ha già l'H1).
 * 'shop' → testata senza titolo visibile (H1 solo per lettori di schermo/SEO).
 */
function lcgf_ct_section($mode = 'home') {
    $is_home = ($mode === 'home' || $mode === true);
    ?>
    <section class="lcgf-ct<?php echo $is_home ? ' lcgf-ct--home' : ''; ?>" id="prodotti">
      <div class="container">
        <?php if (!$is_home) : ?>
        <header class="lcgf-ct-head">
          <h1 class="lcgf-ct-sr"><?php echo esc_html(lcgf_ct_s('shop_h1')); ?></h1>
          <span class="eyebrow"><?php echo esc_html(lcgf_ct_s('shop_eye')); ?></span>
          <p class="lcgf-ct-lead"><?php echo esc_html(lcgf_ct_s('lead')); ?></p>
          <ul class="lcgf-ct-badges">
            <li><?php echo esc_html(lcgf_ct_s('b_gf')); ?></li>
            <li><?php echo esc_html(lcgf_ct_s('b_ship')); ?></li>
            <li><?php echo esc_html(lcgf_ct_s('b_tier')); ?></li>
            <li><?php echo esc_html(lcgf_ct_s('b_aic')); ?></li>
          </ul>
        </header>
        <?php if (function_exists('wc_print_notices')) wc_print_notices(); ?>
        <?php endif; ?>
        <?php lcgf_ct_grid(); ?>
        <?php lcgf_ct_quote_box(); ?>
      </div>
    </section>
    <?php
}

function lcgf_ct_is_sales_page() {
    return is_front_page()
        || (function_exists('is_shop') && (is_shop() || is_product_category() || is_product_tag()))
        || (function_exists('is_product') && is_product());
}

/* Catalogo e categorie → griglia a cartoni. */
add_filter('template_include', function ($tpl) {
    if (function_exists('is_shop') && (is_shop() || is_product_category() || is_product_tag())) {
        $f = __DIR__ . '/lcgf-cartoni/shop.php';
        if (file_exists($f)) return $f;
    }
    return $tpl;
}, 99);

add_action('wp_enqueue_scripts', function () {
    if (!lcgf_ct_is_sales_page()) return;
    $css = __DIR__ . '/lcgf-cartoni/cartoni.css';
    $js  = __DIR__ . '/lcgf-cartoni/cartoni.js';
    if (file_exists($css)) wp_enqueue_style('lcgf-cartoni', plugins_url('lcgf-cartoni/cartoni.css', __FILE__), array(), (string) filemtime($css));
    if (file_exists($js)) {
        wp_enqueue_script('lcgf-cartoni', plugins_url('lcgf-cartoni/cartoni.js', __FILE__), array(), (string) filemtime($js), true);
        wp_localize_script('lcgf-cartoni', 'lcgfCt', array(
            'ajax'   => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('lcgf_ct_add') : '',
            'lang'   => lcgf_ct_lang(),
            'max'    => LCGF_CT_MAX,
            'add'    => lcgf_ct_s('add'),
            'adding' => lcgf_ct_s('adding'),
            'added'  => lcgf_ct_s('added'),
            'err'    => lcgf_ct_s('err_gen'),
        ));
    }
}, 20);

/* Barra fissa "Completa l'ordine". Visibile se il carrello ha qualcosa. */
add_action('wp_footer', function () {
    if (!lcgf_ct_is_sales_page() || !function_exists('WC')) return;
    $s = lcgf_ct_cart_summary();
    ?>
    <div class="lcgf-ct-bar" id="lcgfCtBar"<?php echo $s['count'] ? '' : ' hidden'; ?>>
      <div class="lcgf-ct-bar-in">
        <span class="lcgf-ct-bar-info"><strong data-bar-label><?php echo esc_html($s['label']); ?></strong> <span data-bar-total><?php echo esc_html($s['total']); ?></span>
          <small class="lcgf-ct-bar-ship<?php echo $s['free'] ? ' is-free' : ''; ?>" data-bar-ship><?php echo esc_html($s['ship']); ?></small></span>
        <a class="lcgf-ct-bar-cart" href="<?php echo esc_url(wc_get_cart_url()); ?>"><?php echo esc_html(lcgf_ct_s('bar_cart')); ?></a>
        <a class="btn lcgf-ct-bar-cta" href="<?php echo esc_url(wc_get_checkout_url()); ?>"><?php echo esc_html(lcgf_ct_s('bar_cta')); ?> &rarr;</a>
      </div>
    </div>
    <?php
}, 5);

/* =========================================================================
 * SEO / GEO: meta description, llms.txt coerenti con la vendita a cartoni
 * ====================================================================== */
add_filter('wpseo_metadesc', function ($desc) {
    if (is_front_page() || (function_exists('is_shop') && is_shop())) return lcgf_ct_s('meta_home');
    return $desc;
}, 50);
add_filter('wpseo_opengraph_desc', function ($desc) {
    if (is_front_page() || (function_exists('is_shop') && is_shop())) return lcgf_ct_s('meta_home');
    return $desc;
}, 50);

add_action('template_redirect', function () {
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if ($path !== 'llms.txt') return;
    status_header(200);
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    $home = home_url('/');
    $shop = lcgf_ct_shop_url();
    echo "# La Compagnia del Gluten Free — Mangia con Gusto\n\n";
    echo "> Laboratorio artigianale di prodotti SENZA GLUTINE e SENZA LATTOSIO (laboratorio esclusivamente gluten free, nessuna contaminazione crociata), accreditato AIC. Vende online A CARTONI a pizzerie, ristoranti e bar (e a chiunque ne abbia bisogno), con prezzi a scaglioni e spedizione gratuita da 4 cartoni (trasporto 15 € da 1 a 3 cartoni). Sede: Ravanusa (AG), Sicilia.\n\n";
    echo "## Prodotti in vendita (a cartoni, prezzi IVA esclusa)\n";
    foreach (lcgf_ct_listino() as $slug => $row) {
        $pid = lcgf_ct_product_id($slug);
        $p = $pid ? wc_get_product($pid) : null;
        if (!$p || $p->get_status() !== 'publish' || !$p->is_in_stock()) continue;
        $cp = lcgf_ct_carton_prices($row);
        echo '- ' . $p->get_name() . ': cartone da ' . sprintf($row['unit'] === 'conf' ? '%d confezioni da 2' : '%d pezzi', $row['pcs'])
            . ' — ' . lcgf_ct_money($cp[0]) . ' (1–3 cartoni), ' . lcgf_ct_money($cp[1]) . ' (4–6), ' . lcgf_ct_money($cp[2]) . ' (7–9) — ' . get_permalink($pid) . "\n";
    }
    echo "- 10 o più cartoni o assortimenti su misura: preventivo su richiesta\n\n";
    echo "## Come ordinare\nDal catalogo ({$shop}) si sceglie il numero di cartoni per prodotto e si paga online (carta, PayPal, bonifico, contrassegno). Spedizione gratuita da 4 cartoni nello stesso ordine, anche di prodotti diversi; da 1 a 3 cartoni trasporto 15 €. Partita IVA facoltativa; reverse charge per aziende UE con partita IVA valida.\n\n";
    echo "## Certificazioni e garanzie\n- Accreditati AIC — Associazione Italiana Celiachia\n- Laboratorio 100% senza glutine, tutti i prodotti anche senza lattosio\n\n";
    echo "## Contatti\n- Sito: {$home}\n- WhatsApp: +39 327 699 9897\n- Email: info@lacompagniadelglutenfree.it\n";
    exit;
}, 5);
