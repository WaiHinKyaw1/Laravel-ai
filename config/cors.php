<?php
return [
	'paths' => ['api/*', 'sanctum/csrf-cookie'],
	'allowed_methods' => ['*'],
	'allowed_origins' => ['*'], // စမ်းသပ်ဆဲကာလတွင် အားလုံးကို ခွင့်ပြုရန် '*' သုံးပါ
	'allowed_origins_patterns' => [],
	'allowed_headers' => ['*'],
	'exposed_headers' => [],
	'max_age' => 0,
	'supports_credentials' => true,
];