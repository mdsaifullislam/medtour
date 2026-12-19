<?php
/**
 * Book Hospital Appointment
 * MedTour Services
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/journey.php';

requirePatient();
$pdo = getDbConnection();

$hospitals = $pdo->query("SELECT id, name, location FROM hospitals ORDER BY name ASC")->fetchAll();
$doctors   = $pdo->query("
    SELECT d.id, u.name, d.specialization, d.consultation_fee, d.hospital_id, h.name as hospital_name
    FROM doctors d
    JOIN users u ON d.user_id = u.id
    LEFT JOIN hospitals h ON d.hospital_id = h.id
    ORDER BY u.name ASC
")->fetchAll();

$pageTitle = 'Book Hospital Appointment';
$heroTitle = 'Schedule Hospital Appointment & Consultation';
$heroSubtitle = 'Connect with premier accredited hospital facilities and medical specialists.';

require_once __DIR__ . '/../includes/header.php';
?>

<div style="max-width: 720px; margin: 0 auto;">
    <?php renderJourneyStepBanner('hospital', null); ?>
    <?php if (empty($hospitals) || empty($doctors)): ?>
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon">🏥</div>
                <h3 class="empty-title">Appointments are not open yet</h3>
                <p class="empty-text">
                    <?php echo empty($hospitals)
                        ? 'No partner hospitals are listed yet, so an appointment cannot be requested online right now.'
                        : 'No doctors are listed yet, so an appointment cannot be requested online right now.'; ?>
                    Please contact our patient desk and we will arrange your consultation directly.
                </p>
                <a href="<?php echo url('public/help.php'); ?>" class="btn btn-primary btn-sm">Contact Patient Desk</a>
                <a href="<?php echo url('patient/dashboard.php'); ?>" class="btn btn-outline btn-sm">Back to Dashboard</a>
            </div>
        </div>
    <?php else: ?>
    <div class="card" style="box-shadow: var(--shadow-md);">
        <div class="card-header">
            <div>
                <h2 class="card-title">Hospital Appointment Request</h2>
                <span class="card-subtitle">First choose the hospital, then one of its doctors, then your preferred date</span>
            </div>
            <a href="<?php echo url('patient/bookings.php'); ?>" class="btn btn-outline btn-sm">&larr; My Bookings</a>
        </div>

        <form action="<?php echo url('actions/create_hospital_booking.php'); ?>" method="POST">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label for="hospital_id" class="form-label">Select Partner Hospital <span class="required">*</span></label>
                <select id="hospital_id" name="hospital_id" class="form-select <?php echo fieldError('hospital_id') ? 'is-invalid' : ''; ?>" required>
                    <option value="">— Choose an Accredited Hospital —</option>
                    <?php foreach ($hospitals as $h): ?>
                        <option value="<?php echo e($h['id']); ?>" <?php echo old('hospital_id') == $h['id'] ? 'selected' : ''; ?>>
                            <?php echo e($h['name']); ?> (<?php echo e($h['location']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (fieldError('hospital_id')): ?><span class="form-error"><?php echo e(fieldError('hospital_id')); ?></span><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="doctor_id" class="form-label">Select Medical Doctor / Specialist <span class="required">*</span></label>
                <select id="doctor_id" name="doctor_id" class="form-select <?php echo fieldError('doctor_id') ? 'is-invalid' : ''; ?>" required>
                    <option value="">— Choose a Board-Certified Doctor —</option>
                    <?php foreach ($doctors as $d): ?>
                        <option value="<?php echo e($d['id']); ?>" data-hospital-id="<?php echo e($d['hospital_id'] ?? ''); ?>" <?php echo old('doctor_id') == $d['id'] ? 'selected' : ''; ?>>
                            <?php echo e($d['name']); ?> — <?php echo e($d['specialization']); ?> ($<?php echo number_format($d['consultation_fee'], 2); ?>) <?php echo $d['hospital_name'] ? ' @ ' . e($d['hospital_name']) : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="form-hint" id="doctor_hint">Choose a hospital first — its doctors will appear here.</span>
                <?php if (fieldError('doctor_id')): ?><span class="form-error"><?php echo e(fieldError('doctor_id')); ?></span><?php endif; ?>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="appointment_date" class="form-label">Appointment Date <span class="required">*</span></label>
                    <input type="date" id="appointment_date" name="appointment_date" min="<?php echo date('Y-m-d'); ?>"
                        class="form-control <?php echo fieldError('appointment_date') ? 'is-invalid' : ''; ?>"
                        value="<?php echo e(old('appointment_date')); ?>" required>
                    <?php if (fieldError('appointment_date')): ?><span class="form-error"><?php echo e(fieldError('appointment_date')); ?></span><?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="appointment_time" class="form-label">Preferred Time (Optional)</label>
                    <input type="time" id="appointment_time" name="appointment_time"
                        class="form-control"
                        value="<?php echo e(old('appointment_time', '10:00')); ?>">
                    <span class="form-hint">Hospital visiting hours: 09:00 - 18:00</span>
                </div>
            </div>

            <div class="form-group">
                <label for="notes" class="form-label">Medical Symptoms or Procedure Notes</label>
                <textarea id="notes" name="notes" rows="4" class="form-control"
                    placeholder="Describe relevant medical symptoms, prior diagnoses, or special accessibility requirements..."><?php echo e(old('notes')); ?></textarea>
            </div>

            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-lg); padding: 1rem; margin: 1.5rem 0;">
                <p style="font-size: 0.85rem; color: #475569; line-height: 1.5;">
                    ℹ️ <strong>Status Note:</strong> All appointments begin with status <strong>Pending</strong>. Our patient coordination team will confirm doctor availability within 24 business hours.
                </p>
            </div>

            <div style="display: flex; gap: 1rem; align-items: center;">
                <button type="submit" class="btn btn-primary btn-lg">Submit Appointment Request &rarr;</button>
                <a href="<?php echo url('patient/dashboard.php'); ?>" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<script>
// Only offer doctors who actually work at the chosen hospital, so the
// patient cannot submit a doctor/hospital pair the server must reject.
// Doctors with no hospital affiliation stay available for any hospital.
(function () {
    var hospitalSelect = document.getElementById('hospital_id');
    var doctorSelect = document.getElementById('doctor_id');
    if (!hospitalSelect || !doctorSelect) return;
    var hint = document.getElementById('doctor_hint');
    function filterDoctors() {
        var hospitalId = hospitalSelect.value;
        var visible = 0;
        Array.prototype.forEach.call(doctorSelect.options, function (option) {
            if (!option.value) return;
            var doctorHospital = option.getAttribute('data-hospital-id') || '';
            var show = !hospitalId || !doctorHospital || doctorHospital === hospitalId;
            option.hidden = !show;
            option.disabled = !show;
            if (show) visible++;
        });
        if (doctorSelect.selectedOptions.length && doctorSelect.selectedOptions[0].disabled) {
            doctorSelect.value = '';
        }
        doctorSelect.disabled = !hospitalId;
        if (hint) {
            hint.textContent = !hospitalId
                ? 'Choose a hospital first — its doctors will appear here.'
                : (visible === 0
                    ? 'No doctors are listed for this hospital yet. Please choose another hospital or contact the patient desk.'
                    : visible + ' doctor(s) available at this hospital.');
        }
    }
    hospitalSelect.addEventListener('change', filterDoctors);
    filterDoctors();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
