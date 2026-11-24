<?php
/**
 * RPO Portal — AI Assistant Configuration (Google Gemini)
 *
 * The API key is NEVER hard-coded here and is never sent to the browser.
 * Provide it in ONE of these ways (checked in this order):
 *
 *   1. config/ai.local.php  — copy config/ai.local.php.example, paste your key.
 *                             (This file is git-ignored.)
 *   2. Environment variable GEMINI_API_KEY (set it in Render -> Environment).
 *
 * Get a free key at https://aistudio.google.com/ ("Get API key").
 * Optional environment variables: AI_MODEL (default below), AI_THINKING_LEVEL.
 */

if (is_file(__DIR__ . '/ai.local.php')) {
    require_once __DIR__ . '/ai.local.php';
}

if (!defined('AI_API_KEY'))    define('AI_API_KEY', trim((string) (getenv('GEMINI_API_KEY') ?: '')));
if (!defined('AI_MODEL'))      define('AI_MODEL', trim((string) (getenv('AI_MODEL') ?: 'gemini-3.7-flash')));
if (!defined('AI_API_URL'))    define('AI_API_URL', 'https://generativelanguage.googleapis.com/v1beta/models/' . AI_MODEL . ':generateContent');
if (!defined('AI_MAX_TOKENS')) define('AI_MAX_TOKENS', 1500);             // Gemini counts its "thinking" tokens in this limit
if (!defined('AI_THINKING'))   define('AI_THINKING', trim((string) (getenv('AI_THINKING_LEVEL') ?: 'low')));   // set AI_THINKING_LEVEL=off to disable
if (!defined('AI_TIMEOUT'))    define('AI_TIMEOUT', (int) (getenv('AI_TIMEOUT') ?: 60));   // seconds
if (!defined('AI_RATE_LIMIT')) define('AI_RATE_LIMIT', 15);               // messages per user session...
if (!defined('AI_RATE_WINDOW'))define('AI_RATE_WINDOW', 600);             // ...per this many seconds

/** True when a key is available, so the chat box can be shown. */
function ai_is_configured(): bool {
    return AI_API_KEY !== '';
}
