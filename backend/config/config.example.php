<?php
// Copy to  <xampp>/htdocs/../ridebuddy-private/config.php  (OUTSIDE the web root)
// or point the RIDEBUDDY_CONFIG environment variable at your own file.
return [
  'env' => 'development',                       // 'development' | 'production'
  'db' => ['host'=>'127.0.0.1','port'=>3306,'name'=>'ridebuddy','user'=>'root','pass'=>''],
  'app_origin' => 'http://localhost:5173',      // CORS is locked to this exact origin
  'secret_key' => 'CHANGE_ME_64_RANDOM_HEX_CHARS', // HMAC key for OTP hashing (use: bin2hex(random_bytes(32)))
  'storage_dir' => __DIR__ . '/storage', // uploads, outside web root
  'token_ttl_days' => 14,
  'sms' => ['driver' => 'demo'],                // 'demo' is REFUSED unless env=development AND host is local
  'demo_otp' => '123456',
  'demo_gps' => false,                          // GPS simulator; refused in production
  'otp' => ['ttl_seconds'=>300,'max_attempts'=>5,'max_sends_per_hour'=>5],
  'login' => ['max_failures'=>5,'window_minutes'=>15],
  'driver' => ['min_age'=>25,'required_layers'=>['phone','identity','selfie','driving_licence','insurance','police']],
  'retention' => ['messages_days'=>30,'trip_locations_days'=>14,'documents_days'=>30,'deletion_grace_days'=>7],
  'daily_cutoff_minutes' => 60,                 // daily confirmation closes this long before departure
  'gps' => ['live_max_age_s'=>20,'max_accuracy_m'=>50],
  'staff_totp_issuer' => 'RideBuddy',
];
