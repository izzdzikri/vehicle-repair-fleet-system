<?php

return [
    'python_bin' => env('ML_PYTHON_BIN', 'python3'),
    'models_dir' => env('ML_MODELS_DIR', storage_path('app/ml_models')),
    'dataset_dir' => env('ML_DATASET_DIR', storage_path('app/ml_datasets')),
];
