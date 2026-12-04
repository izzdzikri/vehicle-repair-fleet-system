<?php

return [
    'python_bin' => env('ML_PYTHON_BIN', 'python3'),
    'models_dir' => env('ML_MODELS_DIR', storage_path('app/ml_models')),
];
