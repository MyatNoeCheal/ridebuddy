<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
use RideBuddy\Core\{Config, Http, ApiError};
use RideBuddy\Controllers\{AuthController as A, MeController as M, VerificationController as V, AdminController as AD, ChildrenController as C, DiscoveryController as D,
  NotificationController as N, RouteController as RT, MessageController as MS, ReportController as R, PrivacyController as P, GroupController as G, TripController as T};

try {
  Config::load();
  Http::cors();
  $method = $_SERVER['REQUEST_METHOD'];
  $path = '/' . trim(preg_replace('#^.*?/api/?#', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''), '/');

  $routes = [
    'GET /health' => fn() => Http::json(['status' => 'ok']),
    'GET /config' => [T::class, 'publicConfig'],
    // auth
    'POST /auth/register' => [A::class, 'register'], 'POST /auth/otp/request' => [A::class, 'requestOtp'], 'POST /auth/verify-otp' => [A::class, 'verifyRegistration'],
    'POST /auth/login' => [A::class, 'login'], 'POST /auth/login-otp' => [A::class, 'loginOtp'], 'POST /auth/child-login' => [A::class, 'childLogin'], 'POST /auth/child-device' => [A::class, 'childDevice'], 'POST /auth/password-reset' => [A::class, 'resetPassword'], 'POST /auth/logout' => [A::class, 'logout'],
    // me
    'GET /me' => [M::class, 'show'], 'GET /me/driver-eligibility' => [M::class, 'driverEligibility'],
    'POST /me/phone/request' => [M::class, 'phoneChangeRequest'], 'POST /me/phone/verify' => [M::class, 'phoneChangeVerify'],
    'GET /me/home' => [C::class, 'getHome'], 'PUT /me/home' => [C::class, 'setHome'], 'PUT /me/presence' => [C::class, 'setPresence'], 'POST /presence/heartbeat' => [C::class, 'heartbeat'],
    'POST /me/parent-link' => [C::class, 'linkParent'], 'GET /me/parent-links' => [C::class, 'parentLinks'], 'PATCH /me/parent-links/{id}' => [C::class, 'setShare'], 'POST /guardianships/{id}/respond' => [C::class, 'respond'],
    // verification & vehicles
    'GET /verification' => [V::class, 'index'], 'POST /verification/{layer}' => [V::class, 'submit'],
    'GET /vehicles' => [V::class, 'vehicles'], 'POST /vehicles' => [V::class, 'addVehicle'], 'PATCH /vehicles/{id}' => [V::class, 'updateVehicle'],
    // children
    'GET /children' => [C::class, 'index'], 'POST /children' => [C::class, 'add'],
    'POST /children/{id}/guardian/school-otp/request' => [C::class, 'schoolOtpRequest'], 'POST /children/{id}/guardian/school-otp/verify' => [C::class, 'schoolOtpVerify'], 'POST /children/{id}/guardian/document' => [C::class, 'guardianDocument'],
    'GET /children/{id}/collectors' => [C::class, 'collectors'], 'POST /children/{id}/collectors' => [C::class, 'addCollector'], 'DELETE /children/{id}/collectors/{cid}' => [C::class, 'removeCollector'], 'POST /children/{id}/login-code' => [C::class, 'loginCode'],
    // discovery
    'GET /schools/search' => [D::class, 'schools'], 'GET /locations/search' => [D::class, 'locations'], 'GET /matches' => [D::class, 'matches'],
    // notifications
    'GET /notifications' => [N::class, 'index'], 'GET /notifications/unread' => [N::class, 'unread'], 'POST /notifications/read-all' => [N::class, 'readAll'], 'POST /notifications/{id}/read' => [N::class, 'read'],
    // messaging
    'GET /conversations' => [MS::class, 'index'], 'POST /conversations' => [MS::class, 'request'], 'POST /conversations/{id}/respond' => [MS::class, 'respond'],
    'GET /conversations/{id}/messages' => [MS::class, 'messages'], 'POST /conversations/{id}/messages' => [MS::class, 'send'], 'POST /blocks' => [MS::class, 'block'], 'DELETE /blocks/{id}' => [MS::class, 'unblock'],
    'POST /reports' => [R::class, 'create'],
    // groups
    'POST /groups' => [G::class, 'create'], 'GET /groups/mine' => [G::class, 'mine'], 'GET /groups/open' => [G::class, 'open'], 'GET /groups/{id}' => [G::class, 'show'], 'GET /groups/{id}/preview' => [G::class, 'preview'],
    'POST /groups/{id}/join' => [G::class, 'join'], 'POST /groups/{id}/invite' => [G::class, 'invite'], 'POST /groups/{id}/members/{child_id}/approve' => [G::class, 'approve'], 'POST /groups/{id}/agreement' => [G::class, 'acceptAgreement'],
    'POST /groups/{id}/leave' => [G::class, 'leave'], 'POST /groups/{id}/close' => [G::class, 'close'], 'POST /groups/{id}/drivers' => [G::class, 'addDriver'],
    'POST /groups/{id}/rota/generate' => [G::class, 'generateRota'], 'POST /groups/{id}/rota/{rota_id}/volunteer' => [G::class, 'volunteer'], 'POST /groups/{id}/rota/{rota_id}/cannot-drive' => [G::class, 'cannotDrive'],
    'POST /groups/{id}/daily' => [G::class, 'daily'], 'POST /groups/{id}/ratings' => [G::class, 'rate'],
    // trips
    'GET /home' => [T::class, 'home'], 'GET /me/student-home' => [T::class, 'studentHome'], 'POST /groups/{id}/trips/start' => [T::class, 'start'], 'POST /trips/{id}/location' => [T::class, 'location'], 'GET /trips/{id}/state' => [T::class, 'state'],
    'GET /trips/{id}/dropoff-code' => [T::class, 'dropoffCode'], 'POST /trips/{id}/checkin' => [T::class, 'checkin'], 'POST /trips/{id}/safety' => [T::class, 'safety'],
    'POST /trips/{id}/share' => [T::class, 'share'], 'DELETE /share-links/{id}' => [T::class, 'revokeShare'], 'GET /share/{token}' => [T::class, 'publicView'], 'POST /demo/trips/{id}/tick' => [T::class, 'demoTick'],
    // combined-trip routing
    'GET /routes/partners' => [RT::class, 'partners'], 'POST /routes/plan' => [RT::class, 'plan'], 'GET /routes/group' => [RT::class, 'groupRoute'],
    // privacy
    'GET /privacy/consents' => [P::class, 'consents'], 'POST /privacy/consents' => [P::class, 'setConsent'], 'GET /privacy/requests' => [P::class, 'requests'], 'POST /privacy/requests' => [P::class, 'createRequest'],
    'DELETE /privacy/requests/{id}' => [P::class, 'cancel'], 'GET /privacy/export/{id}' => [P::class, 'download'],
    // admin (separate namespace; every handler enforces staff role itself)
    'POST /admin/login' => [AD::class, 'login'], 'GET /admin/me' => [AD::class, 'me'], 'POST /admin/logout' => [AD::class, 'logout'], 'GET /admin/overview' => [AD::class, 'overview'], 'GET /admin/queue' => [AD::class, 'queue'],
    'GET /admin/cases/{kind}/{id}' => [AD::class, 'caseDetail'], 'POST /admin/cases/{kind}/{id}/decision' => [AD::class, 'decide'], 'POST /admin/cases/{kind}/{id}/assign' => [AD::class, 'assign'],
    'GET /admin/documents/{id}' => [AD::class, 'document'], 'POST /admin/reports/{id}/update' => [AD::class, 'updateReport'], 'GET /admin/reports/{id}/messages' => [AD::class, 'reportMessages'],
    'POST /admin/suspensions' => [AD::class, 'suspend'], 'POST /admin/suspensions/{id}/lift' => [AD::class, 'lift'], 'GET /admin/audit' => [AD::class, 'audit'],
  ];
  $handler = null; $params = [];
  foreach ($routes as $key => $h) {
    [$m, $pat] = explode(' ', $key, 2);
    if ($m !== $method) continue;
    $rx = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pat) . '$#';
    if (preg_match($rx, $path, $mm)) { $handler = $h; $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY); break; }
  }
  if (!$handler) throw new ApiError(404, 'not_found', 'That endpoint does not exist.');
  foreach ($params as $k => $v) if (in_array($k, ['id', 'cid', 'child_id', 'rota_id'], true) && !ctype_digit($v)) throw new ApiError(404, 'not_found', 'That endpoint does not exist.');
  is_array($handler) ? $handler[0]::{$handler[1]}($params) : $handler();
} catch (ApiError $e) {
  Http::error($e);
} catch (\Throwable $e) {
  error_log('[RideBuddy] ' . get_class($e) . ': ' . $e->getMessage());
  Http::error(new ApiError(500, 'server_error', 'Something went wrong on our side. Please try again.'));
}