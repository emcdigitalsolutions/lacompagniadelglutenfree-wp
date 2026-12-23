<?php
/**
 * Aggiornamento una tantum (dicembre 2026): nelle pagine «Spedizioni e resi» e «Condizioni di
 * vendita» (IT/EN/DE/FR) la vecchia regola «gratuita oltre € 200» diventa quella a cartoni.
 * Tutto o niente: se una frase non corrisponde non si cambia nessuna pagina. Il testo di prima
 * resta nel meta `_lcgf_prima_spedizione_cartoni`. Eseguito, il file si toglie dal server.
 */
if (!defined('ABSPATH')) exit;

add_action('wp_loaded', function () {
    // add_option riesce una volta sola: due visite insieme non lo eseguono due volte.
    if (get_option('lcgf_agg_spedizione_v1') || !add_option('lcgf_agg_spedizione_v1', 'in corso', '', false)) return;
    global $wpdb;

    $it = 'Il trasporto costa <strong>€ 15,00</strong> per ordini da 1 a 3 cartoni. La <strong>spedizione è gratuita da 4 cartoni</strong> nello stesso ordine, anche di prodotti diversi.';
    $en = 'Shipping costs <strong>€ 15.00</strong> for orders of 1 to 3 cartons. <strong>Shipping is free from 4 cartons</strong> in the same order, even of different products.';
    $de = 'Der Versand kostet <strong>15,00 €</strong> für Bestellungen von 1 bis 3 Kartons. Der <strong>Versand ist ab 4 Kartons</strong> in derselben Bestellung <strong>kostenlos</strong>, auch bei verschiedenen Produkten.';
    $fr = 'Le transport coûte <strong>15,00 €</strong> pour les commandes de 1 à 3 cartons. La <strong>livraison est gratuite dès 4 cartons</strong> dans la même commande, même de produits différents.';

    $regole = array(
        30 => array('~Le spese di spedizione sono [^\n]{0,300}?200,00[^\n]{0,120}?importo\.~u', $it),
        96 => array('~Shipping costs are [^\n]{0,300}?200\.00[^\n]{0,120}?amount is reached\.~u', $en),
        97 => array('~Die Versandkosten werden [^\n]{0,300}?200,00[^\n]{0,140}?automatisch angewandt\.~u', $de),
        98 => array('~Les frais d[^\n]{0,300}?200,00[^\n]{0,140}?montant est atteint\.~u', $fr),
        34 => array('~Le spese di spedizione sono [^\n]{0,300}?200,00</strong>\.~u', $it),
        84 => array('~Shipping costs are [^\n]{0,300}?200\.00</strong>\.~u', $en),
        85 => array('~Die Versandkosten werden [^\n]{0,300}?200,00[^\n]{0,30}?</strong>\.~u', $de),
        86 => array('~Les frais d[^\n]{0,300}?200,00[^\n]{0,30}?</strong>\.~u', $fr),
    );

    $nuovi = array();
    foreach ($regole as $id => $r) {
        $testo = (string) $wpdb->get_var($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'page'", $id));
        $n = 0;
        $nuovo = preg_replace($r[0], $r[1], $testo, -1, $n);
        if ($n !== 1 || !is_string($nuovo)) {
            update_option('lcgf_agg_spedizione_v1', "fermo: pagina $id, corrispondenze $n", false);
            return;
        }
        $nuovi[$id] = array($testo, $nuovo);
    }
    foreach ($nuovi as $id => $t) {
        update_post_meta($id, '_lcgf_prima_spedizione_cartoni', wp_slash($t[0]));
        $wpdb->update($wpdb->posts, array(
            'post_content'      => $t[1],
            'post_modified'     => current_time('mysql'),
            'post_modified_gmt' => current_time('mysql', true),
        ), array('ID' => $id));
        clean_post_cache($id);
    }
    update_option('lcgf_agg_spedizione_v1', 'fatto ' . current_time('mysql'), false);
    do_action('cache_enabler_clear_complete_cache');
});
