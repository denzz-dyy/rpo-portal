<?php
/**
 * RPO Portal — AI Assistant Configuration
 *
 * The API key is NEVER hard-coded here and is never sent to the browser.
 * Provide it in ONE of these ways (checked in this order):
 *
 *   1. config/ai.local.php  — copy config/ai.local.php.example, paste your key.
 *                             (This file is git-ignored.)
 *   2. Environment variable ANTHROPIC_API_KEY (e.g. Apache SetEnv, or Laragon env).
 *
 * Get a key at https://console.anthropic.com/ (API keys).
 */

if (is_file(__DIR__ . '/ai.local.php')) {
    require_once __DIR__ . '/ai.local.php';
}

if (!defined('AI_API_KEY'))    define('AI_API_KEY', (string) (getenv('ANTHROPIC_API_KEY') ?: ''));
if (!defined('AI_API_URL'))    define('AI_API_URL', 'https://api.anthropic.com/v1/messages');
if (!defined('AI_MODEL'))      define('AI_MODEL', 'claude-haiku-5-5');   // fast + low cost; try 'claude-sonnet-5-5' for higher quality
if (!defined('AI_MAX_TOKENS')) define('AI_MAX_TOKENS', 700);
if (!defined('AI_TIMEOUT'))    define('AI_TIMEOUT', 30);                  // seconds
if (!defined('AI_RATE_LIMIT')) define('AI_RATE_LIMIT', 15);               // messages per user session...
if (!defined('AI_RATE_WINDOW'))define('AI_RATE_WINDOW', 600);             // ...per this many seconds

/** True when a key is available, so the chat box can be shown. */
function ai_is_configured(): bool {
    return AI_API_KEY !== '';
}
