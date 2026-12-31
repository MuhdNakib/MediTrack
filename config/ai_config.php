<?php

// MediTrack Gemini AI Configuration

require_once __DIR__ . '/ai_secret.php';

define('GEMINI_API_KEY', MEDT_GEMINI_SECRET);

define('GEMINI_MODEL', 'gemini-3.5-flash-lite');

define(
    'GEMINI_API_URL',
    'https://generativelanguage.googleapis.com/v1beta/models/' .
    GEMINI_MODEL . ':generateContent'
);

?>