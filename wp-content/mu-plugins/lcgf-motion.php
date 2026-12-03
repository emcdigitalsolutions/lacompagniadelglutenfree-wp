<?php
/**
 * Plugin Name: LCGF — Movimento e rifiniture grafiche
 * Description: Livello di animazioni leggere su tutto il sito (3/12/2026):
 *   comparsa morbida delle sezioni allo scorrimento, barra di avanzamento in
 *   alto, parallasse della hero, contatori animati, riflesso sui bottoni,
 *   carte che si sollevano al passaggio. Niente librerie esterne; rispetta
 *   "riduci movimento" del sistema; gli elementi già visibili al caricamento
 *   non vengono mai nascosti (nessun effetto sull'LCP).
 *   Include anche il riquadro logo della pagina Chi siamo.
 *
 * @author EMC Digital Solutions
 */

if (!defined('ABSPATH')) exit;

add_action('wp_enqueue_scripts', function () {
    $css = __DIR__ . '/lcgf-motion/motion.css';
    $js  = __DIR__ . '/lcgf-motion/motion.js';
    if (file_exists($css)) wp_enqueue_style('lcgf-motion', plugins_url('lcgf-motion/motion.css', __FILE__), array(), (string) filemtime($css));
    if (file_exists($js))  wp_enqueue_script('lcgf-motion', plugins_url('lcgf-motion/motion.js', __FILE__), array(), (string) filemtime($js), true);
}, 30);

add_action('wp_body_open', function () {
    echo '<div class="lcgf-progress" aria-hidden="true"><span></span></div>' . "\n";
}, 1);
