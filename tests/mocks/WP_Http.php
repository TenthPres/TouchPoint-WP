<?php

// Stands in for WordPress's HTTP client; tests extend it to answer requests.
if (!class_exists('WP_Http')) {
    class WP_Http
    {
    }
}
