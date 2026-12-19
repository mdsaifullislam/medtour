<?php
/**
 * Patient Dashboard
 * MedTour Services
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/journey.php';

requirePatient();
$patientId = currentPatientId();
$user = currentUser();

$pdo = getDbConnection();

// Dynamic patient counts
$hStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ?");
$hStmt->execute([$patientId]);
$hCount = (int)$hStmt->fetchColumn();

$htStmt = $pdo->prepare("SELECT COUNT(*) FROM hotel_bookings WHERE patient_id = ?");
$htStmt->execute([$patientId]);
$htCount = (int)$htStmt->fetchColumn();

$tStmt = $pdo->prepare("SELECT COUNT(*) FROM transport_bookings WHERE patient_id = ?");
$tStmt->execute([$patientId]);
$tCount = (int)$tStmt->fetchColumn();

$vStmt = $pdo->prepare("SELECT COUNT(*) FROM visa_bookings WHERE patient_id = ?");
$vStmt->execute([$patientId]);
$vCount = (int)$vStmt->fetchColumn();

// Upcoming appointments (next first)
$stmtRecent = $pdo->prepare("
    SELECT a.id, a.reference_no, a.appointment_date, a.status, h.name as hospital_name, u.name as doctor_name
    FROM appointments a
    LEFT JOIN hospitals h ON a.hospital_id = h.id
    LEFT JOIN doctors d ON a.doctor_id = d.id
    LEFT JOIN users u ON d.user_id = u.id
    WHERE a.patient_id = ?
      AND a.appointment_date >= CURDATE()
      AND LOWER(a.status) IN ('pending', 'approved', 'confirmed')
    ORDER BY a.appointment_date ASC
    LIMIT 5
");
$stmtRecent->execute([$patientId]);
$upcomingAppointments = $stmtRecent->fetchAll();

$journey = patientJourney($pdo, $patientId);
$journeySteps = journeySteps();

$pageTitle = 'Patient Dashboard';
$heroTitle = 'Welcome back, ' . $user['name'] . ' 👋';
$heroSubtitle = 'Your journey in order: hospital appointment, medical visa, recovery hotel, then transport.';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Journey: where you are and what to do next -->
<div class="card" style="margin-bottom: 2.5rem; background: linear-gradient(135deg, #f0f9ff 0%, #f0fdf4 100%); border-color: #bae6fd;">
    <div style="display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
        <div style="max-width: 640px;">
            <span class="badge badge-info" style="margin-bottom: 0.5rem;">Your Medical Journey</span>
            <h2 style="font-size: 1.35rem; font-weight: 800; color: #0f172a; margin-bottom: 0.35rem;"><?php echo e($journey['headline']); ?></h2>
            <p style="color: #475569; font-size: 0.9rem; line-height: 1.6;"><?php echo e($journey['message']); ?></p>
            <?php if ($journey['appointment']): ?>
                <p style="color: #075985; font-size: 0.85rem; margin-top: 0.5rem;">
                    Next appointment: <strong><?php echo formatDate($journey['appointment']['appointment_date']); ?></strong>
                    <?php if (!empty($journey['appointment']['hospital_name'])): ?>
                        at <?php echo e($journey['appointment']['hospital_name']); ?>
                    <?php endif; ?>
                    (<?php echo e(ucfirst(strtolower($journey['appointment']['status']))); ?>)
                </p>
            <?php endif; ?>
        </div>
        <a href="<?php echo url($journey['cta_path']); ?>" class="btn btn-primary btn-lg"><?php echo e($journey['cta_label']); ?></a>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
        <?php foreach ($journeySteps as $key => $step): ?>
            <?php $state = $journey['steps'][$key]['state']; ?>
            <a href="<?php echo url($step['path']); ?>" style="display: block; text-decoration: none; background: #ffffff; border: 2px solid <?php echo $state === 'next' ? 'var(--primary)' : 'var(--border-color)'; ?>; border-radius: var(--radius-lg); padding: 0.9rem 1rem; opacity: <?php echo $state === 'upcoming' ? '0.65' : '1'; ?>;">
                <div style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">STEP <?php echo $step['step']; ?> <?php echo $step['icon']; ?></div>
                <div style="font-weight: 700; color: #0f172a; margin: 0.2rem 0;"><?php echo e($step['label']); ?></div>
                <div style="font-size: 0.8rem; font-weight: 600; color: <?php echo $state === 'done' ? '#15803d' : ($state === 'next' ? 'var(--primary)' : '#b45309'); ?>;">
                    <?php echo ['done' => '✓ Confirmed', 'in_progress' => '⏳ In progress', 'next' => '→ Do this next', 'upcoming' => 'Upcoming'][$state]; ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">🏥</div>
        <div class="stat-value"><?php echo $hCount; ?></div>
        <div class="stat-label">Hospital Appointments</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">📄</div>
        <div class="stat-value"><?php echo $vCount; ?></div>
        <div class="stat-label">Visa Applications</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">🏨</div>
        <div class="stat-value"><?php echo $htCount; ?></div>
        <div class="stat-label">Hotel Bookings</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">🚗</div>
        <div class="stat-value"><?php echo $tCount; ?></div>
        <div class="stat-label">Medical Transfers</div>
    </div>
</div>

<!-- Quick Actions Banner -->
<div class="card" style="margin-bottom: 2.5rem; background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%); border-color: #bae6fd;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h2 style="font-size: 1.25rem; font-weight: 800; color: #0f172a; margin-bottom: 0.25rem;">Book a New Healthcare Service</h2>
            <p style="color: #475569; font-size: 0.875rem;">Book in journey order: hospital appointment, then visa, hotel and transport around the confirmed date.</p>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
            <a href="<?php echo url('patient/hospital.php'); ?>" class="btn btn-primary btn-sm">1. 🏥 Hospital Appointment</a>
            <a href="<?php echo url('patient/visa.php'); ?>" class="btn btn-outline btn-sm">2. 📄 Visa Application</a>
            <a href="<?php echo url('patient/hotel.php'); ?>" class="btn btn-secondary btn-sm">3. 🏨 Hotel Reservation</a>
            <a href="<?php echo url('patient/transport.php'); ?>" class="btn btn-success btn-sm">4. 🚗 Medical Transfer</a>
        </div>
    </div>
</div>

<!-- Recent Appointments Table -->
<div class="card">
    <div class="card-header">
        <div>
            <h3 class="card-title">Upcoming Hospital Appointments</h3>
            <span class="card-subtitle">Your next hospital visits, soonest first</span>
        </div>
        <a href="<?php echo url('patient/bookings.php'); ?>" class="btn btn-outline btn-sm">View All Bookings &rarr;</a>
    </div>

    <?php if (empty($upcomingAppointments)): ?>
        <div class="empty-state">
            <div class="empty-icon">🗓️</div>
            <h4 class="empty-title">No upcoming appointments</h4>
            <p class="empty-text">You have no upcoming medical consultations or surgeries. Start your journey with step 1.</p>
            <a href="<?php echo url('patient/hospital.php'); ?>" class="btn btn-primary btn-sm">Book Your First Appointment &rarr;</a>
        </div>
    <?php else: ?>
        <div class="table-container" style="box-shadow: none; border: none; margin-bottom: 0;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Hospital</th>
                        <th>Doctor</th>
                        <th>Appointment Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($upcomingAppointments as $apt): ?>
                        <tr>
                            <td><strong style="font-family: monospace; color: var(--primary);"><?php echo e($apt['reference_no'] ?: '#' . $apt['id']); ?></strong></td>
                            <td><?php echo e($apt['hospital_name'] ?? 'General Partner Hospital'); ?></td>
                            <td><?php echo e($apt['doctor_name'] ?? 'Attending Specialist'); ?></td>
                            <td><?php echo formatDateTime($apt['appointment_date']); ?></td>
                            <td><?php echo renderStatusBadge($apt['status']); ?></td>
                            <td>
                                <?php if (strtolower($apt['status']) === 'pending'): ?>
                                    <a href="<?php echo url('patient/cancel_booking.php?type=hospital&id=' . $apt['id']); ?>" class="btn btn-danger btn-sm">Cancel</a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-size: 0.8rem;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
