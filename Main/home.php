<?php
require_once __DIR__ . '/../base.php';

// Block vendors from accessing consumer pages
redirectVendorToDashboard();

$_title = 'Home page';
$_css[] = '/LastCallNearBite/Main/css/home.css';

include __DIR__ . '/../Header/header.php';
?>

<?php if ($info = temp('info')): ?>
    <div id="home-flash-alert" class="home-login-strip" role="status" aria-live="polite">
        <div class="home-login-strip-inner">
            <span class="home-login-strip-msg"><?= htmlspecialchars($info) ?></span>
            <button type="button" id="home-flash-close" class="home-login-strip-close" aria-label="Dismiss">&times;</button>
        </div>
    </div>
<?php endif; ?>

<?php
// Default fallback coordinates (Setapak / Kuala Lumpur area)
$default_lat = 3.2131;
$default_lng = 101.7226;
$default_radius = 5;

$isConsumerUser = isLoggedIn() && (($_SESSION['role'] ?? '') === 'Consumer');
$currentConsumerId = $isConsumerUser ? (int) $_SESSION['userId'] : 0;

// Persist GPS coordinates in session (and DB for logged-in consumers) when supplied via GET
if (isset($_GET['lat'], $_GET['lng']) && is_numeric($_GET['lat']) && is_numeric($_GET['lng'])) {
    $latVal = floatval($_GET['lat']);
    $lngVal = floatval($_GET['lng']);

    $_SESSION['consumer_location'] = [
        'lat' => $latVal,
        'lng' => $lngVal,
    ];

    if ($currentConsumerId > 0) {
        try {
            $stmtSaveLoc = $pdo->prepare("UPDATE consumers SET latitude = ?, longitude = ? WHERE consumerId = ?");
            $stmtSaveLoc->execute([$latVal, $lngVal, $currentConsumerId]);
        } catch (PDOException $e) {
            // Ignore non-fatal location persistence error so page still loads
        }
    }
}

if (isset($_GET['radius']) && is_numeric($_GET['radius'])) {
    $_SESSION['consumer_radius'] = max(1, min(50, floatval($_GET['radius'])));
}

$has_saved_gps = false;
$user_lat = $default_lat;
$user_lng = $default_lng;

if (isset($_SESSION['consumer_location']['lat'], $_SESSION['consumer_location']['lng'])) {
    $user_lat = floatval($_SESSION['consumer_location']['lat']);
    $user_lng = floatval($_SESSION['consumer_location']['lng']);
    $has_saved_gps = true;
} elseif ($currentConsumerId > 0) {
    try {
        $stmtGetLoc = $pdo->prepare("SELECT latitude, longitude FROM consumers WHERE consumerId = ?");
        $stmtGetLoc->execute([$currentConsumerId]);
        $dbLoc = $stmtGetLoc->fetch();
        if ($dbLoc && $dbLoc['latitude'] !== null && $dbLoc['longitude'] !== null) {
            $user_lat = floatval($dbLoc['latitude']);
            $user_lng = floatval($dbLoc['longitude']);
            $_SESSION['consumer_location'] = [
                'lat' => $user_lat,
                'lng' => $user_lng,
            ];
            $has_saved_gps = true;
        }
    } catch (PDOException $e) {
        // Fallback to default coordinates
    }
}

$radius_km = isset($_SESSION['consumer_radius']) ? floatval($_SESSION['consumer_radius']) : $default_radius;
$selected_category = $_GET['category'] ?? 'all';
$selected_halal    = $_GET['halal'] ?? 'all';
$has_custom_gps    = $has_saved_gps;

$listings = [];
$mapVendorsList = [];
$queryError = null;

try {
    $sql = "
        SELECT v.storeName, v.vendorId, v.halalStatus, v.latitude, v.longitude,
               i.itemId, i.itemName, i.availableQty, i.oriPrice, i.discPrice, i.itemPhoto, i.pickupStartTime, i.pickupEndTime,
               (6371 * acos(
                   GREATEST(-1, LEAST(1,
                       cos(radians(:lat1)) * cos(radians(v.latitude)) * cos(radians(v.longitude) - radians(:lng))
                       + sin(radians(:lat2)) * sin(radians(v.latitude))
                   ))
               )) AS distance
        FROM items i
        JOIN vendors v ON i.vendorId = v.vendorId
        WHERE i.itemStatus = 'Active'
          AND i.availableQty > 0
          AND v.latitude IS NOT NULL
          AND v.longitude IS NOT NULL
    ";

    $params = [
        'lat1' => $user_lat,
        'lng'  => $user_lng,
        'lat2' => $user_lat,
    ];

    if ($selected_category !== 'all') {
        $sql .= " AND i.categoryId = (SELECT categoryId FROM categories WHERE categoryName = :cat LIMIT 1)";
        $params['cat'] = $selected_category;
    }
    if ($selected_halal !== 'all') {
        $sql .= " AND v.halalStatus = :halal";
        $params['halal'] = $selected_halal;
    }

    $sql .= " HAVING distance <= :radius ORDER BY distance ASC";
    $params['radius'] = $radius_km;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $listings = $stmt->fetchAll();

    $mapVendors = [];
    foreach ($listings as $row) {
        $vid = (int) $row['vendorId'];
        if (!isset($mapVendors[$vid])) {
            $mapVendors[$vid] = [
                'vendorId'  => $vid,
                'storeName' => $row['storeName'],
                'lat'       => (float) $row['latitude'],
                'lng'       => (float) $row['longitude'],
                'distance'  => round((float) $row['distance'], 1),
            ];
        }
    }
    $mapVendorsList = array_values($mapVendors);
} catch (PDOException $e) {
    $queryError = $e->getMessage();
}
?>

<!-- Location & Filter Bar -->
<section class="filter-bar">
    <div class="location-control">
        <button id="gps-btn" type="button" onclick="requestUserLocation()">📍 Use My Current GPS</button>
        <span id="location-status">
            <?= $has_custom_gps
                ? 'GPS Active (' . number_format($user_lat, 4) . ', ' . number_format($user_lng, 4) . ')'
                : 'Default: Setapak, KL' ?>
        </span>
        <label for="radius-range">Radius:</label>
        <input type="range" id="radius-range" min="1" max="20" value="<?= htmlspecialchars((string) $radius_km) ?>" oninput="updateRadiusLabel(this.value)" onchange="applyFilters()">
        <span id="radius-val"><?= htmlspecialchars((string) $radius_km) ?> km</span>
    </div>
    <div class="dropdown-filters">
        <select id="category-filter" onchange="applyFilters()">
            <option value="all" <?= ($selected_category === 'all') ? 'selected' : '' ?>>All Categories</option>
            <option value="Bakery & Pastries" <?= ($selected_category === 'Bakery & Pastries') ? 'selected' : '' ?>>Bakery & Pastries</option>
            <option value="Ready-to-Eat" <?= ($selected_category === 'Ready-to-Eat') ? 'selected' : '' ?>>Ready-to-Eat</option>
            <option value="Chilled Cakes & Desserts" <?= ($selected_category === 'Chilled Cakes & Desserts') ? 'selected' : '' ?>>Chilled Cakes & Desserts</option>
        </select>
        <select id="halal-filter" onchange="applyFilters()">
            <option value="all" <?= ($selected_halal === 'all') ? 'selected' : '' ?>>All Halal Status</option>
            <option value="Halal Certified" <?= ($selected_halal === 'Halal Certified') ? 'selected' : '' ?>>Halal Certified</option>
            <option value="Muslim-Friendly / Pork-Free" <?= ($selected_halal === 'Muslim-Friendly / Pork-Free') ? 'selected' : '' ?>>Muslim-Friendly / Pork-Free</option>
        </select>
    </div>
</section>

<!-- Main Split-Screen Viewport Container -->
<main class="discovery-container">
    <!-- Left Column: Google Maps JavaScript API Canvas -->
    <div class="map-wrapper">
        <div id="map" class="map-canvas"></div>
    </div>

    <!-- Right Column: Distance-Sorted Itemized Catalog -->
    <div class="catalog-wrapper">
        <div id="listings-feed">
            <?php if ($queryError !== null): ?>
                <p class="error-msg">Database Query Error: <?= htmlspecialchars($queryError) ?></p>
            <?php elseif ($listings): ?>
                <?php foreach ($listings as $row): ?>
                    <?php
                        $discount_pct = ($row['oriPrice'] > 0)
                            ? round((($row['oriPrice'] - $row['discPrice']) / $row['oriPrice']) * 100)
                            : 0;
                        $photoUrl = vendorPhotoUrl($row['itemPhoto'] ?? '');
                    ?>
                    <div class="item-card">
                        <?php if ($photoUrl): ?>
                            <img src="<?= htmlspecialchars($photoUrl) ?>" alt="<?= htmlspecialchars($row['itemName']) ?>" class="card-img">
                        <?php else: ?>
                            <div class="card-img-placeholder">[ Food Photo ]</div>
                        <?php endif; ?>

                        <div class="card-details">
                            <h3><?= htmlspecialchars($row['itemName']) ?></h3>
                            <p class="store-meta"><?= htmlspecialchars($row['storeName']) ?> • <?= number_format((float) $row['distance'], 1) ?> km away</p>
                            <div class="pricing-badge">
                                <span class="current-price"><?= htmlspecialchars(formatRM($row['discPrice'])) ?></span>
                                <span class="original-price"><?= htmlspecialchars(formatRM($row['oriPrice'])) ?></span>
                                <span class="discount-tag"><?= $discount_pct ?>% OFF</span>
                            </div>
                            <div class="tags-row">
                                <span class="badge-halal"><?= htmlspecialchars($row['halalStatus']) ?></span>
                                <span class="badge-stock">Available: <?= (int) $row['availableQty'] ?> sets</span>
                            </div>
                            <p class="pickup-time">Pickup window: <?= htmlspecialchars(formatShortTime($row['pickupStartTime'])) ?> - <?= htmlspecialchars(formatShortTime($row['pickupEndTime'])) ?></p>
                            <a href="storefront.php?vendorId=<?= (int) $row['vendorId'] ?>" class="btn-storefront">Select & View Storefront</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="no-listings">No active surplus listings available within <?= htmlspecialchars((string) $radius_km) ?> km matching the selected filters.</p>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Geolocation, Filter & Google Maps Handling Script -->
<script>
    const currentState = {
        lat: <?= json_encode($has_custom_gps ? $user_lat : null) ?>,
        lng: <?= json_encode($has_custom_gps ? $user_lng : null) ?>,
        centerLat: <?= json_encode((float) $user_lat) ?>,
        centerLng: <?= json_encode((float) $user_lng) ?>,
        radiusKm: <?= json_encode((float) $radius_km) ?>,
        vendors: <?= json_encode($mapVendorsList) ?>
    };

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function(m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
        });
    }

    function initDiscoveryMap() {
        if (!window.google || !window.google.maps) {
            return;
        }

        const center = { lat: currentState.centerLat, lng: currentState.centerLng };
        const map = new google.maps.Map(document.getElementById('map'), {
            center: center,
            zoom: 12
        });

        new google.maps.Marker({
            position: center,
            map: map,
            title: 'Your Current Location'
        });

        new google.maps.Circle({
            map: map,
            center: center,
            radius: currentState.radiusKm * 1000,
            strokeColor: '#0d6efd',
            strokeOpacity: 0.8,
            strokeWeight: 1.5,
            fillColor: '#0d6efd',
            fillOpacity: 0.08
        });

        const bounds = new google.maps.LatLngBounds();
        bounds.extend(center);

        const infoWindow = new google.maps.InfoWindow();

        currentState.vendors.forEach(function(vendor) {
            const pos = { lat: vendor.lat, lng: vendor.lng };
            const marker = new google.maps.Marker({
                position: pos,
                map: map,
                title: vendor.storeName + ' (' + vendor.distance + ' km)'
            });

            marker.addListener('click', function() {
                infoWindow.setContent(
                    '<div>' +
                    '<strong>' + escapeHtml(vendor.storeName) + '</strong><br>' +
                    escapeHtml(String(vendor.distance)) + ' km away<br>' +
                    '<a href="storefront.php?vendorId=' + encodeURIComponent(vendor.vendorId) + '">View Storefront</a>' +
                    '</div>'
                );
                infoWindow.open(map, marker);
            });

            bounds.extend(pos);
        });

        if (currentState.vendors.length > 0) {
            map.fitBounds(bounds);
        }
    }

    function updateRadiusLabel(val) {
        document.getElementById('radius-val').innerText = val + ' km';
    }

    function buildHomeUrl(overrides = {}) {
        const params = new URLSearchParams();
        const lat = Object.prototype.hasOwnProperty.call(overrides, 'lat') ? overrides.lat : currentState.lat;
        const lng = Object.prototype.hasOwnProperty.call(overrides, 'lng') ? overrides.lng : currentState.lng;
        const radius = document.getElementById('radius-range').value;
        const category = document.getElementById('category-filter').value;
        const halal = document.getElementById('halal-filter').value;

        if (lat !== null && lng !== null) {
            params.set('lat', lat);
            params.set('lng', lng);
        }
        if (radius) {
            params.set('radius', radius);
        }
        if (category && category !== 'all') {
            params.set('category', category);
        }
        if (halal && halal !== 'all') {
            params.set('halal', halal);
        }

        const queryString = params.toString();
        return 'home.php' + (queryString ? '?' + queryString : '');
    }

    function requestUserLocation() {
        const statusEl = document.getElementById('location-status');
        const btnEl = document.getElementById('gps-btn');

        if (!navigator.geolocation) {
            alert('Geolocation is not supported by your browser.');
            return;
        }

        btnEl.disabled = true;
        statusEl.innerText = 'Locating...';

        navigator.geolocation.getCurrentPosition(
            function(position) {
                window.location.href = buildHomeUrl({
                    lat: position.coords.latitude.toFixed(6),
                    lng: position.coords.longitude.toFixed(6)
                });
            },
            function(error) {
                btnEl.disabled = false;
                statusEl.innerText = 'GPS unavailable';

                let msg = 'Unable to retrieve your location.';
                if (error.code === error.PERMISSION_DENIED) {
                    msg = 'Location permission was denied. Please allow location access in your browser settings.';
                } else if (error.code === error.POSITION_UNAVAILABLE) {
                    msg = 'Location information is currently unavailable.';
                } else if (error.code === error.TIMEOUT) {
                    msg = 'Location request timed out. Please try again.';
                }
                alert(msg);
            },
            {
                enableHighAccuracy: false,
                timeout: 10000,
                maximumAge: 60000
            }
        );
    }

    function applyFilters() {
        window.location.href = buildHomeUrl();
    }

    (function () {
        const flashEl = document.getElementById('home-flash-alert');
        const closeBtn = document.getElementById('home-flash-close');
        if (!flashEl) {
            return;
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                flashEl.remove();
            });
        }
        setTimeout(function () {
            if (flashEl && flashEl.parentNode) {
                flashEl.remove();
            }
        }, 5000);
    })();
</script>
<script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyBTUUP7qnfV-oEWLXNRQU4I0xrDrN9sB2k&callback=initDiscoveryMap" async defer></script>

<?php include __DIR__ . '/../Footer/footer.php'; ?>