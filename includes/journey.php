<?php
/**
 * Patient Journey Logic
 * MedTour Services
 *
 * A medical trip has a natural order, and every page should present the
 * services in that order so patients never book travel around a date that
 * is not confirmed yet:
 *
 *   1. Hospital appointment  — treatment and date are agreed first.
 *   2. Medical visa          — needs the hospital's invitation letter.
 *   3. Hotel                 — stay is arranged around the confirmed dates.
 *   4. Transport             — transfers are scheduled last, once the
 *                              arrival time and address are known.
 */

require_once __DIR__ . '/helpers.php';

/**
 * The four journey steps, in the order a patient should complete them.
 *
 * @return array<string, array{step:int, label:string, icon:string, path:string, blurb:string}>
 */
function journeySteps(): array
{
    return [
        'hospital' => [
            'step'  => 1,
            'label' => 'Hospital Appointment',
            'icon'  => '🏥',
            'path'  => 'patient/hospital.php',
            'blurb' => 'Agree the treatment, doctor and date first — everything else is planned around this.',
        ],
        'visa' => [
            'step'  => 2,
            'label' => 'Medical Visa',
            'icon'  => '📄',
            'path'  => 'patient/visa.php',
            'blurb' => 'Apply once the appointment is confirmed; the hospital invitation letter supports the application.',
        ],
        'hotel' => [
            'step'  => 3,
            'label' => 'Recovery Hotel',
            'icon'  => '🏨',
            'path'  => 'patient/hotel.php',
            'blurb' => 'Book the stay around your confirmed appointment dates, near the hospital.',
        ],
        'transport' => [
            'step'  => 4,
            'label' => 'Medical Transport',
            'icon'  => '🚗',
            'path'  => 'patient/transport.php',
            'blurb' => 'Schedule airport and hospital transfers last, once arrival time and address are known.',
        ],
    ];
}

/**
 * Booking link for a service that respects who is signed in.
 * Only patients can book; guests are sent to log in, and doctors/admins
 * are sent to their own dashboard instead of a patient page that would
 * bounce them straight back out.
 */
function serviceBookingUrl(string $serviceKey): string
{
    $steps = journeySteps();
    $user  = function_exists('currentUser') ? currentUser() : null;

    if ($user === null) {
        return url('public/login.php');
    }
    if (($user['role'] ?? '') === ROLE_PATIENT && isset($steps[$serviceKey])) {
        return url($steps[$serviceKey]['path']);
    }
    if (($user['role'] ?? '') === ROLE_DOCTOR) {
        return url('doctor/dashboard.php');
    }
    if (($user['role'] ?? '') === ROLE_ADMIN) {
        return url('admin/dashboard.php');
    }
    return url('public/index.php');
}

/**
 * The patient's next upcoming appointment (pending or confirmed),
 * used to anchor visa/hotel/transport dates to the treatment date.
 */
function nextAppointment(PDO $pdo, int $patientId): ?array
{
    $stmt = $pdo->prepare("
        SELECT a.id, a.reference_no, a.appointment_date, a.status,
               h.name AS hospital_name, u.name AS doctor_name
        FROM appointments a
        LEFT JOIN hospitals h ON a.hospital_id = h.id
        LEFT JOIN doctors d ON a.doctor_id = d.id
        LEFT JOIN users u ON d.user_id = u.id
        WHERE a.patient_id = ?
          AND a.appointment_date >= CURDATE()
          AND LOWER(a.status) IN ('pending', 'approved', 'confirmed')
        ORDER BY a.appointment_date ASC
        LIMIT 1
    ");
    $stmt->execute([$patientId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Where the patient stands in the journey and what they should do next.
 *
 * @return array{
 *     steps: array<string, array{state:string, active:int}>,
 *     next_key: ?string,
 *     headline: string,
 *     message: string,
 *     cta_label: string,
 *     cta_path: string,
 *     appointment: ?array
 * }
 */
function patientJourney(PDO $pdo, int $patientId): array
{
    $tables = [
        'hospital'  => 'appointments',
        'visa'      => 'visa_bookings',
        'hotel'     => 'hotel_bookings',
        'transport' => 'transport_bookings',
    ];

    $active    = []; // pending / approved / confirmed
    $confirmed = []; // approved / confirmed / completed
    foreach ($tables as $key => $table) {
        $stmt = $pdo->prepare("
            SELECT
                SUM(LOWER(status) IN ('pending', 'approved', 'confirmed')) AS active_count,
                SUM(LOWER(status) IN ('approved', 'confirmed', 'completed')) AS confirmed_count
            FROM `$table`
            WHERE patient_id = ?
        ");
        $stmt->execute([$patientId]);
        $row = $stmt->fetch() ?: [];
        $active[$key]    = (int)($row['active_count'] ?? 0);
        $confirmed[$key] = (int)($row['confirmed_count'] ?? 0);
    }

    $appointment = nextAppointment($pdo, $patientId);
    $steps       = journeySteps();

    // Decide the single next action, in journey order.
    if ($active['hospital'] === 0) {
        $nextKey  = 'hospital';
        $headline = 'Start with your hospital appointment';
        $message  = 'Treatment and date come first. Once the hospital confirms, '
                  . 'your visa, hotel and transport can be planned around that date.';
    } elseif ($confirmed['hospital'] === 0) {
        $nextKey  = null;
        $headline = 'Waiting for hospital confirmation';
        $message  = 'Your appointment request is pending. Avoid paying for '
                  . 'non-refundable travel or lodging until the hospital confirms the date.';
    } elseif ($active['visa'] === 0) {
        $nextKey  = 'visa';
        $headline = 'Appointment confirmed — apply for your medical visa';
        $message  = 'The hospital invitation letter supports your visa application. '
                  . 'If the consulate asks for proof of accommodation, a refundable hotel '
                  . 'reservation (step 3) can be made before the visa is issued.';
    } elseif ($active['hotel'] === 0) {
        $nextKey  = 'hotel';
        $headline = 'Book your recovery hotel';
        $message  = 'Choose lodging near the hospital covering your appointment date, '
                  . 'with a day or two either side for arrival and recovery.';
    } elseif ($active['transport'] === 0) {
        $nextKey  = 'transport';
        $headline = 'Arrange your transfers';
        $message  = 'Schedule airport pickup and hospital transfers now that your '
                  . 'arrival time and hotel address are known.';
    } else {
        $nextKey  = null;
        $headline = 'Your journey is fully arranged';
        $message  = 'Appointment, visa, hotel and transport are all in place. '
                  . 'Track every reference and status from My Bookings.';
    }

    // Progress state per step: done / in progress / next / upcoming.
    $states = [];
    foreach ($steps as $key => $step) {
        if ($confirmed[$key] > 0) {
            $state = 'done';
        } elseif ($active[$key] > 0) {
            $state = 'in_progress';
        } elseif ($key === $nextKey) {
            $state = 'next';
        } else {
            $state = 'upcoming';
        }
        $states[$key] = ['state' => $state, 'active' => $active[$key]];
    }

    return [
        'steps'       => $states,
        'next_key'    => $nextKey,
        'headline'    => $headline,
        'message'     => $message,
        'cta_label'   => $nextKey !== null
            ? $steps[$nextKey]['icon'] . ' ' . $steps[$nextKey]['label'] . ' →'
            : 'View My Bookings →',
        'cta_path'    => $nextKey !== null ? $steps[$nextKey]['path'] : 'patient/bookings.php',
        'appointment' => $appointment,
    ];
}

/**
 * Small "Step X of 4" banner shown at the top of each booking form,
 * with the appointment date the booking should be planned around.
 */
function renderJourneyStepBanner(string $serviceKey, ?array $appointment): void
{
    $steps = journeySteps();
    if (!isset($steps[$serviceKey])) {
        return;
    }
    $step = $steps[$serviceKey];
    ?>
    <div style="background: #f0f9ff; border: 1px solid #bae6fd; border-radius: var(--radius-lg); padding: 1rem 1.25rem; margin-bottom: 1.5rem;">
        <p style="font-size: 0.85rem; color: #075985; line-height: 1.6; margin: 0;">
            <strong>Step <?php echo $step['step']; ?> of 4 — <?php echo e($step['label']); ?>.</strong>
            <?php echo e($step['blurb']); ?>
            <?php if ($appointment): ?>
                <br>Your <?php echo e(strtolower($appointment['status'])); ?> appointment is
                <strong><?php echo formatDate($appointment['appointment_date']); ?></strong>
                <?php if (!empty($appointment['hospital_name'])): ?>
                    at <?php echo e($appointment['hospital_name']); ?>
                <?php endif; ?>
                — plan this booking around that date.
            <?php elseif ($serviceKey !== 'hospital'): ?>
                <br>No upcoming appointment on file yet — booking the
                <a href="<?php echo url('patient/hospital.php'); ?>" style="font-weight: 700;">hospital appointment (step 1)</a>
                first makes the dates for this step much easier to choose.
            <?php endif; ?>
        </p>
    </div>
    <?php
}
