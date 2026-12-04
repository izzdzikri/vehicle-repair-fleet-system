<?php

return [
    'rate_limit_guest_per_minute' => (int) env('CHATBOT_RATE_LIMIT_GUEST_PER_MIN', 15),
    'rate_limit_auth_per_minute' => (int) env('CHATBOT_RATE_LIMIT_AUTH_PER_MIN', 60),
    'gemini_daily_cap_guest' => (int) env('CHATBOT_GEMINI_DAILY_CAP_GUEST', 100),
    'gemini_daily_cap_auth' => (int) env('CHATBOT_GEMINI_DAILY_CAP_AUTH', 150),
];
