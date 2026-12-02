<?php
declare(strict_types=1);
namespace RideBuddy\Controllers;
use RideBuddy\Core\{Db, Http, Validator, ApiError, Config};
use RideBuddy\Services\{Auth, Guard, Storage, Crypto, Notify};

final class VerificationController {
  private const DRIVER_LAYERS = ['driving_licence', 'insurance', 'police'];

  private static function layersFor(array $u): array {
    return $u['account_type'] === 'adult' ? ['identity', 'selfie', 'driving_licence', 'insurance', 'police'] : ['identity', 'selfie', 'school_proof'];
  }

  /** GET /verification */
  public static function index(): void {
    $u = Auth::requireUser();
    $rows = Db::all('SELECT v.layer, v.status, v.expires_at, v.decision_note, r.message_en AS reason FROM verifications v
                     LEFT JOIN rejection_reasons r ON r.id = v.rejection_reason_id WHERE v.user_id = ?', [$u['id']]);
    $by = []; foreach ($rows as $r) $by[$r['layer']] = $r;
    $out = [['layer' => 'phone', 'status' => $by['phone']['status'] ?? 'not_started', 'expires_at' => $by['phone']['expires_at'] ?? null]];
    foreach (self::layersFor($u) as $l) {
      $r = $by[$l] ?? [];
      $out[] = ['layer' => $l, 'status' => $r['status'] ?? 'not_started', 'expires_at' => $r['expires_at'] ?? null,
                'reason' => $r['reason'] ?? null, 'note' => $r['decision_note'] ?? null, 'driver_only' => in_array($l, self::DRIVER_LAYERS, true)];
    }
    Http::json(['layers' => $out]);
  }

  /** POST /verification/{layer}  (multipart: document, value, birth_date, expires_at) */
  public static function submit(array $p): void {
    $u = Auth::requireUser(); Guard::notSuspended($u);
    $layer = $p['layer'] ?? '';
    if (!in_array($layer, self::layersFor($u), true)) throw new ApiError(422, 'bad_layer', 'That verification is not available for your account.');
    if ($u['phone_verified_at'] === null) throw new ApiError(403, 'phone_not_verified', 'Verify your phone number first.');
    $existing = Db::one('SELECT * FROM verifications WHERE user_id = ? AND layer = ?', [$u['id'], $layer]);
    if ($existing && $existing['status'] === 'approved' && (!$existing['expires_at'] || strtotime($existing['expires_at']) > strtotime('+30 days'))) {
      throw new ApiError(409, 'already_approved', 'This is already approved. You can renew it within 30 days of expiry.');
    }
    $v = new Validator($_POST);
    $value = null; $typedBirth = null; $expires = null;
    if (in_array($layer, ['identity', 'driving_licence'], true)) { $value = $v->str('value', 4, 40, $layer === 'identity' ? 'Enter your ID number.' : 'Enter your licence number.'); }
    if ($layer === 'identity') $typedBirth = $v->birthDate('birth_date');
    if (in_array($layer, ['driving_licence', 'insurance'], true)) {
      $expires = (string)($_POST['expires_at'] ?? '');
      $d = \DateTime::createFromFormat('Y-m-d', $expires);
      if (!$d || $d->format('Y-m-d') !== $expires || $expires <= date('Y-m-d')) $v->fail('expires_at', 'Enter a future expiry date.');
    }
    if (empty($_FILES['document'])) $v->fail('document', 'Add a photo or PDF.');
    $v->check();
    $file = Storage::saveUpload($_FILES['document']);
    $retain = (int)Config::get('retention.documents_days', 30);

    Db::tx(function () use ($u, $layer, $value, $typedBirth, $expires, $file, $retain, $existing) {
      if ($existing) {                                   // replace previous documents
        foreach (Db::all('SELECT id, storage_name FROM verification_documents WHERE verification_id = ? AND deleted_at IS NULL', [$existing['id']]) as $d) {
          Storage::delete($d['storage_name']);
          Db::run('UPDATE verification_documents SET deleted_at = NOW() WHERE id = ?', [$d['id']]);
        }
      }
      Db::run("INSERT INTO verifications (user_id, layer, status, value_hash, typed_birth_date, expires_at, submitted_at)
               VALUES (?,?, 'pending', ?, ?, ?, NOW())
               ON DUPLICATE KEY UPDATE status='pending', value_hash=VALUES(value_hash), typed_birth_date=VALUES(typed_birth_date),
                 expires_at=VALUES(expires_at), submitted_at=NOW(), decided_at=NULL, rejection_reason_id=NULL, decision_note=NULL,
                 reviewer_id=NULL, assigned_staff_id=NULL, confirmed_birth_date=NULL",
        [$u['id'], $layer, $value ? Crypto::idHash($value) : null, $typedBirth, $expires]);
      $vid = (int)Db::one('SELECT id FROM verifications WHERE user_id = ? AND layer = ?', [$u['id'], $layer])['id'];
      Db::run('INSERT INTO verification_documents (verification_id, storage_name, mime, size_bytes, delete_after) VALUES (?,?,?,?, CURDATE() + INTERVAL ? DAY)',
        [$vid, $file['name'], $file['mime'], $file['size'], $retain]);
    });
    Http::json(['layer' => $layer, 'status' => 'pending'], 201);
  }

  // ---------- Vehicles ----------
  /** GET /vehicles */
  public static function vehicles(): void {
    $u = Auth::requireUser();
    Http::json(['vehicles' => Db::all('SELECT id, make, model, colour, plate_display, capacity, status, decision_note FROM vehicles WHERE owner_user_id = ?', [$u['id']])]);
  }
  /** POST /vehicles */
  public static function addVehicle(): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $in = Http::body(); $v = new Validator($in);
    $make = $v->str('make', 2, 40, 'Enter the make, e.g. Toyota.'); $model = $v->str('model', 1, 40, 'Enter the model.');
    $colour = $v->str('colour', 0, 30, 'Colour is too long.'); $plate = $v->str('plate', 4, 20, 'Enter the number plate.');
    $cap = (int)($in['capacity'] ?? 0); if ($cap < 2 || $cap > 12) $v->fail('capacity', 'Seats must be between 2 and 12 (including the driver).');
    $v->check();
    $hash = Crypto::idHash($plate);
    if (Db::one('SELECT id FROM vehicles WHERE plate_hash = ?', [$hash])) throw new ApiError(409, 'plate_taken', 'This number plate is already registered.', ['plate' => 'Already registered.']);
    $id = Db::insert('INSERT INTO vehicles (owner_user_id, make, model, colour, plate_display, plate_hash, capacity) VALUES (?,?,?,?,?,?,?)',
      [$u['id'], $make, $model, $colour ?: null, strtoupper($plate), $hash, $cap]);
    Http::json(['id' => $id, 'status' => 'pending'], 201);
  }
  /** PATCH /vehicles/{id} – changing plate, make or model invalidates approval until re-reviewed. */
  public static function updateVehicle(array $p): void {
    $u = Auth::requireUser(); Guard::parent($u);
    $veh = Db::one('SELECT * FROM vehicles WHERE id = ? AND owner_user_id = ?', [(int)$p['id'], $u['id']]);
    if (!$veh) throw new ApiError(404, 'not_found', 'Vehicle not found.');
    $in = Http::body(); $changed = false; $plate = $veh['plate_display']; $hash = $veh['plate_hash'];
    if (isset($in['plate']) && Crypto::normalize((string)$in['plate']) !== Crypto::normalize($veh['plate_display'])) {
      $hash = Crypto::idHash((string)$in['plate']); $plate = strtoupper(trim((string)$in['plate'])); $changed = true;
      if (Db::one('SELECT id FROM vehicles WHERE plate_hash = ? AND id <> ?', [$hash, $veh['id']])) throw new ApiError(409, 'plate_taken', 'This number plate is already registered.');
    }
    $make = isset($in['make']) ? trim((string)$in['make']) : $veh['make']; $model = isset($in['model']) ? trim((string)$in['model']) : $veh['model'];
    if ($make !== $veh['make'] || $model !== $veh['model']) $changed = true;
    $cap = isset($in['capacity']) ? (int)$in['capacity'] : (int)$veh['capacity'];
    if ($cap < 2 || $cap > 12) throw new ApiError(422, 'validation_failed', 'Seats must be between 2 and 12.', ['capacity' => 'Between 2 and 12.']);
    if ($cap !== (int)$veh['capacity']) $changed = true;
    Db::run('UPDATE vehicles SET make=?, model=?, plate_display=?, plate_hash=?, capacity=?, status = IF(?, "pending", status), decided_at = IF(?, NULL, decided_at) WHERE id = ?',
      [$make, $model, $plate, $hash, $cap, $changed ? 1 : 0, $changed ? 1 : 0, $veh['id']]);
    Http::json(['status' => $changed ? 'pending' : $veh['status'], 'needs_review' => $changed]);
  }
}
