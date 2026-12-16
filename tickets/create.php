<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - CREATE TICKET
|--------------------------------------------------------------------------
| Form laporan hanya untuk role user.
| Identitas pelapor diambil dari database.
| Nama field dipertahankan agar sesuai dengan tickets/store.php.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role('user');

require_once __DIR__ . '/../config/database.php';


/* =========================================================
   USER INFORMATION
========================================================= */

$userId = current_user_id();

if ($userId === null) {

    http_response_code(403);

    exit('Identitas pengguna tidak valid.');

}


try {

    $userStmt = $pdo->prepare(
        'SELECT id, name, email, phone
         FROM users
         WHERE id = :id AND is_active = 1
         LIMIT 1'
    );

    $userStmt->execute([
        ':id' => (int) $userId
    ]);

    $user = $userStmt->fetch(PDO::FETCH_ASSOC);


    if (!$user) {

        http_response_code(403);

        exit(
            'Akun tidak ditemukan atau tidak aktif.'
        );

    }


    /* =====================================================
       FETCH CATEGORIES
    ===================================================== */

    $categories = $pdo->query(
        'SELECT id, name
         FROM categories
         ORDER BY name ASC'
    )->fetchAll(PDO::FETCH_ASSOC);


    /* =====================================================
       FETCH PRIORITIES
    ===================================================== */

    $priorities = $pdo->query(
        'SELECT id, name, priority_level
         FROM ticket_priorities
         ORDER BY priority_level ASC'
    )->fetchAll(PDO::FETCH_ASSOC);


} catch (Throwable $exception) {

    error_log(
        '[School Care Create Ticket] '
        . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        'Form laporan tidak dapat dimuat. Silakan coba kembali.'
    );

}


/* =========================================================
   SESSION ERROR AND OLD INPUT
========================================================= */

$error = $_SESSION['ticket_error'] ?? '';

$old = $_SESSION['ticket_old'] ?? [];

unset(
    $_SESSION['ticket_error'],
    $_SESSION['ticket_old']
);


$error = is_string($error)
    ? $error
    : '';

$old = is_array($old)
    ? $old
    : [];


/* =========================================================
   HELPER
========================================================= */

function sc_ticket_create_escape(mixed $value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   RESTORE OLD PRIORITY
========================================================= */

$oldPriorityId = (string) (
    $old['priority_id'] ?? ''
);

$oldPriorityReason = (string) (
    $old['priority_reason'] ?? ''
);

$oldPriorityIsCritical = false;


foreach ($priorities as $priority) {

    if (

        (string) ($priority['id'] ?? '') === $oldPriorityId

        && strtolower(
            trim(
                (string) ($priority['name'] ?? '')
            )
        ) === 'critical'

    ) {

        $oldPriorityIsCritical = true;

        break;

    }

}


/* =========================================================
   PAGE CONFIGURATION
========================================================= */

$baseUrl = rtrim(
    (string) SCHOOL_CARE_BASE_URL,
    '/'
);

$pageTitle = 'Buat Laporan';

$pageDescription =
    'Sampaikan kendala atau permasalahan di lingkungan sekolah.';

$pageCss = 'tickets';


require_once __DIR__ . '/../includes/header.php';

?>


<main class="page-content">

    <section class="tickets-page ticket-form-page">


        <!-- PAGE HEADER -->

        <div class="tickets-page-heading">

            <div>

                <p class="tickets-eyebrow">
                    HELPDESK / NEW REPORT
                </p>

                <h2 class="tickets-heading-title">
                    Buat Laporan
                </h2>

                <p class="tickets-heading-description">

                    Isi informasi berikut dengan jelas agar laporan
                    dapat ditangani dengan tepat.

                </p>

            </div>


            <a
                class="ticket-button ticket-button-secondary"
                href="<?= sc_ticket_create_escape($baseUrl) ?>/tickets/index.php"
            >

                <span aria-hidden="true">←</span>

                Kembali ke daftar

            </a>

        </div>


        <!-- ERROR MESSAGE -->

        <?php if ($error !== ''): ?>

            <div
                class="ticket-alert ticket-alert-error"
                role="alert"
            >

                <?= sc_ticket_create_escape($error) ?>

            </div>

        <?php endif; ?>


        <!-- MAIN FORM -->

        <form
            class="ticket-form-card"
            action="<?= sc_ticket_create_escape($baseUrl) ?>/tickets/store.php"
            method="POST"
        >

            <?= csrf_field() ?>


            <!-- =================================================
                 SECTION 1: REPORTER INFORMATION
            ================================================== -->

            <div class="ticket-form-section-heading">

                <span
                    class="ticket-form-step"
                    aria-hidden="true"
                >01</span>

                <div>

                    <h3>Informasi Pelapor</h3>

                    <p>
                        Informasi ini diambil dari akun yang sedang digunakan.
                    </p>

                </div>

            </div>


            <div class="ticket-identity-grid">


                <!-- NAME -->

                <div class="ticket-field">

                    <label for="reporter_name">
                        Nama Pelapor
                    </label>

                    <input
                        type="text"
                        id="reporter_name"
                        value="<?= sc_ticket_create_escape($user['name'] ?? '') ?>"
                        readonly
                    >

                </div>


                <!-- EMAIL -->

                <div class="ticket-field">

                    <label for="reporter_email">
                        Email Pelapor
                    </label>

                    <input
                        type="email"
                        id="reporter_email"
                        value="<?= sc_ticket_create_escape($user['email'] ?? '') ?>"
                        readonly
                    >

                </div>


                <!-- PHONE -->

                <div class="ticket-field">

                    <label for="reporter_phone">
                        Nomor HP Pelapor
                    </label>

                    <input
                        type="text"
                        id="reporter_phone"
                        value="<?= sc_ticket_create_escape($user['phone'] ?? '') ?>"
                        readonly
                    >

                    <?php if (empty($user['phone'])): ?>

                        <p class="ticket-field-hint">
                            Nomor HP belum diisi pada profil akun.
                        </p>

                    <?php endif; ?>

                </div>

            </div>


            <div class="ticket-form-divider"></div>


            <!-- =================================================
                 SECTION 2: REPORT DETAILS
            ================================================== -->

            <div class="ticket-form-section-heading">

                <span
                    class="ticket-form-step"
                    aria-hidden="true"
                >02</span>

                <div>

                    <h3>Detail Laporan</h3>

                    <p>
                        Jelaskan permasalahan dan pilih kategori
                        serta tingkat prioritas.
                    </p>

                </div>

            </div>


            <!-- SUBJECT -->

            <div class="ticket-field">

                <label for="subject">

                    Judul Laporan

                    <span class="ticket-required">*</span>

                </label>

                <input
                    type="text"
                    id="subject"
                    name="subject"
                    maxlength="200"
                    required
                    value="<?= sc_ticket_create_escape($old['subject'] ?? '') ?>"
                    placeholder="Contoh: Komputer laboratorium tidak menyala"
                >

                <p class="ticket-field-hint">
                    Gunakan judul yang singkat dan mudah dipahami.
                </p>

            </div>


            <!-- CATEGORY AND PRIORITY -->

            <div class="ticket-form-grid">


                <!-- CATEGORY -->

                <div class="ticket-field">

                    <label for="category_id">

                        Kategori

                        <span class="ticket-required">*</span>

                    </label>

                    <select
                        id="category_id"
                        name="category_id"
                        required
                    >

                        <option value="">
                            Pilih kategori
                        </option>


                        <?php foreach ($categories as $category): ?>

                            <option
                                value="<?= (int) ($category['id'] ?? 0) ?>"
                                <?= (string) ($old['category_id'] ?? '') === (string) ($category['id'] ?? '')
                                    ? 'selected'
                                    : '' ?>
                            >

                                <?= sc_ticket_create_escape(
                                    $category['name'] ?? ''
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- PRIORITY -->

                <div class="ticket-field">

                    <label for="priority_id">

                        Prioritas

                        <span class="ticket-required">*</span>

                    </label>

                    <select
                        id="priority_id"
                        name="priority_id"
                        required
                    >

                        <option value="">
                            Pilih prioritas
                        </option>


                        <?php foreach ($priorities as $priority): ?>

                            <option

                                value="<?= (int) ($priority['id'] ?? 0) ?>"

                                data-priority-name="<?= sc_ticket_create_escape(
                                    strtolower(
                                        (string) ($priority['name'] ?? '')
                                    )
                                ) ?>"

                                <?= $oldPriorityId === (string) ($priority['id'] ?? '')
                                    ? 'selected'
                                    : '' ?>

                            >

                                <?= sc_ticket_create_escape(
                                    $priority['name'] ?? ''
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>


            <!-- =================================================
                 CRITICAL WARNING
            ================================================== -->

            <div
                class="ticket-critical-warning"
                id="criticalWarning"
                role="status"
                <?= $oldPriorityIsCritical ? '' : 'hidden' ?>
            >

                <strong>
                    Perhatian: Prioritas Critical
                </strong>

                <p>

                    Prioritas Critical digunakan untuk gangguan serius
                    yang membutuhkan penanganan segera dan berdampak
                    besar terhadap layanan sekolah.

                    Admin akan memverifikasi prioritas laporan.

                </p>

            </div>


            <!-- CRITICAL REASON -->

            <div
                class="ticket-field ticket-critical-reason"
                id="criticalReasonContainer"
                <?= $oldPriorityIsCritical ? '' : 'hidden' ?>
            >

                <label for="priority_reason">

                    Alasan Memilih Prioritas Critical

                    <span class="ticket-required">*</span>

                </label>

                <textarea
                    id="priority_reason"
                    name="priority_reason"
                    maxlength="500"
                    <?= $oldPriorityIsCritical ? 'required' : '' ?>
                    placeholder="Jelaskan dampak gangguan dan alasan laporan membutuhkan penanganan segera..."
                ><?= sc_ticket_create_escape($oldPriorityReason) ?></textarea>

                <p class="ticket-field-hint">
                    Maksimal 500 karakter.
                </p>

            </div>


            <!-- DESCRIPTION -->

            <div class="ticket-field">

                <label for="description">

                    Deskripsi Permasalahan

                    <span class="ticket-required">*</span>

                </label>

                <textarea
                    id="description"
                    name="description"
                    required
                    placeholder="Jelaskan apa yang terjadi, lokasi kendala, kapan mulai terjadi, dan dampaknya..."
                ><?= sc_ticket_create_escape($old['description'] ?? '') ?></textarea>

                <p class="ticket-field-hint">

                    Berikan detail yang cukup agar petugas
                    dapat memahami masalahnya.

                </p>

            </div>


            <!-- FORM ACTIONS -->

            <div class="ticket-form-actions">

                <a
                    class="ticket-button ticket-button-secondary"
                    href="<?= sc_ticket_create_escape($baseUrl) ?>/tickets/index.php"
                >

                    Batal

                </a>

                <button
                    type="submit"
                    class="ticket-button ticket-button-primary"
                >

                    Kirim Laporan

                    <span aria-hidden="true">→</span>

                </button>

            </div>

        </form>

    </section>

</main>


<!-- =========================================================
     PRIORITY INTERACTION
========================================================= -->

<script>
(() => {

    const prioritySelect =
        document.getElementById('priority_id');

    const warning =
        document.getElementById('criticalWarning');

    const reasonContainer =
        document.getElementById('criticalReasonContainer');

    const reasonInput =
        document.getElementById('priority_reason');


    if (
        !prioritySelect ||
        !warning ||
        !reasonContainer ||
        !reasonInput
    ) {
        return;
    }


    const updatePriorityForm = () => {

        const selectedOption =
            prioritySelect.options[
                prioritySelect.selectedIndex
            ];

        const isCritical =
            selectedOption?.dataset.priorityName === 'critical';


        warning.hidden = !isCritical;

        reasonContainer.hidden = !isCritical;

        reasonInput.required = isCritical;


        /*
         * Isi alasan tidak langsung dihapus jika pengguna
         * mengganti prioritas sementara, lalu memilih Critical lagi.
         */

    };


    prioritySelect.addEventListener(
        'change',
        updatePriorityForm
    );

    updatePriorityForm();

})();
</script>


<?php require __DIR__ . '/../includes/footer.php'; ?>