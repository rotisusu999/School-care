<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
$policyBaseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$policyAcceptUrl = $policyBaseUrl . '/auth/accept-policy.php';
$policyLogoutUrl = $policyBaseUrl . '/auth/logout.php';
?>

<style>
/* =========================================
   SCHOOLCARE POLICY MODAL
========================================= */

.sc-policy-overlay {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(9, 23, 42, 0.72);
    backdrop-filter: blur(5px);
}

.sc-policy-overlay.active {
    display: flex;
}

.sc-policy-modal {
    width: 100%;
    max-width: 760px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 24px 70px rgba(0, 0, 0, 0.25);
    font-family: "Segoe UI", Arial, sans-serif;
    animation: scPolicyAppear .25s ease;
}

@keyframes scPolicyAppear {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* HEADER */

.sc-policy-header {
    padding: 23px 28px;
    border-bottom: 1px solid #e8edf2;
    background: #ffffff;
}

.sc-policy-brand {
    color: #0f766e;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
    margin-bottom: 7px;
}

.sc-policy-header h2 {
    color: #102c4c;
    font-size: 23px;
    margin: 0;
    font-weight: 700;
}

.sc-policy-subtitle {
    margin-top: 7px;
    color: #64748b;
    font-size: 13px;
}

/* CONTENT */

.sc-policy-content {
    padding: 24px 28px;
    overflow-y: auto;
    flex: 1;
    min-height: 0;
    color: #334155;
    font-size: 13px;
    line-height: 1.7;
    scrollbar-width: thin;
    scrollbar-color: #cbd5e1 transparent;
}

.sc-policy-content h3 {
    color: #102c4c;
    font-size: 15px;
    margin: 21px 0 8px;
}

.sc-policy-content h3:first-child {
    margin-top: 0;
}

.sc-policy-content p {
    margin: 7px 0;
}

.sc-policy-content ul {
    padding-left: 21px;
    margin: 7px 0 14px;
}

.sc-policy-content li {
    padding-left: 3px;
    margin-bottom: 5px;
}

.sc-policy-note {
    padding: 13px 15px;
    margin-top: 18px;
    border-left: 3px solid #0f766e;
    background: #f0fdfa;
    border-radius: 5px;
}

/* FOOTER */

.sc-policy-footer {
    padding: 19px 28px 23px;
    border-top: 1px solid #e8edf2;
    background: #ffffff;
}

.sc-policy-checkbox {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    color: #334155;
    font-size: 13px;
    line-height: 1.5;
    cursor: pointer;
    margin-bottom: 18px;
}

.sc-policy-checkbox input {
    width: 17px;
    height: 17px;
    margin-top: 2px;
    flex-shrink: 0;
    accent-color: #2563eb;
    cursor: pointer;
}

.sc-policy-actions {
    display: flex;
    justify-content: flex-end;
    gap: 11px;
}

.sc-policy-btn {
    padding: 11px 24px;
    border: none;
    border-radius: 7px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s ease;
}

.sc-policy-btn:disabled {
    background: #cbd5e1;
    color: #64748b;
    cursor: not-allowed;
}

.sc-policy-accept {
    background: #2563eb;
    color: #ffffff;
}

.sc-policy-accept:not(:disabled):hover {
    background: #1d4ed8;
}

.sc-policy-decline {
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #e2e8f0;
}

.sc-policy-decline:hover {
    background: #e2e8f0;
}

.sc-policy-version {
    text-align: center;
    color: #94a3b8;
    font-size: 11px;
    margin-top: 15px;
}

/* RESPONSIVE */

@media (max-width: 600px) {
    .sc-policy-overlay {
        padding: 10px;
    }

    .sc-policy-modal {
        max-height: 94vh;
        border-radius: 11px;
    }

    .sc-policy-header,
    .sc-policy-content,
    .sc-policy-footer {
        padding-left: 19px;
        padding-right: 19px;
    }

    .sc-policy-header h2 {
        font-size: 19px;
    }

    .sc-policy-actions {
        flex-direction: column-reverse;
    }

    .sc-policy-btn {
        width: 100%;
    }
}
</style>

<div class="sc-policy-overlay" id="schoolCarePolicy">

    <div class="sc-policy-modal" role="dialog"
         aria-modal="true"
         aria-labelledby="scPolicyTitle">

        <!-- HEADER -->
        <div class="sc-policy-header">

            <div class="sc-policy-brand">SCHOOLCARE</div>

            <h2 id="scPolicyTitle">
                Kebijakan Penggunaan Sistem
            </h2>

            <div class="sc-policy-subtitle">
                Harap baca dan pahami kebijakan berikut sebelum
                melanjutkan penggunaan SchoolCare.
            </div>

        </div>

        <!-- POLICY CONTENT -->
        <div class="sc-policy-content">

            <h3>1. Pendahuluan</h3>

            <p>
                SchoolCare merupakan sistem berbasis web yang
                digunakan untuk mengelola layanan IT Helpdesk
                di lingkungan sekolah.
            </p>

            <p>
                Kebijakan ini mengatur penggunaan sistem,
                pengelolaan akun, perlindungan data, keamanan,
                dan tanggung jawab setiap pengguna.
            </p>

            <h3>2. Kebijakan Akun dan Hak Akses</h3>

            <p>SchoolCare memiliki tiga jenis pengguna:</p>

            <ul>
                <li><b>Administrator:</b> Mengelola akun, tiket,
                    penugasan teknisi, serta administrasi sistem.</li>

                <li><b>Technician:</b> Menangani tiket yang
                    ditugaskan dan memperbarui proses penyelesaian.</li>

                <li><b>User:</b> Membuat laporan, memantau tiket,
                    serta mengelola informasi profil pribadi.</li>
            </ul>

            <p>
                Pengguna tidak diperbolehkan mengakses akun atau
                informasi milik pihak lain tanpa izin.
            </p>

            <h3>3. Kebijakan Privasi Data</h3>

            <p>
                Sistem dapat mengumpulkan informasi berupa nama,
                username, email, nomor telepon, serta informasi
                yang berkaitan dengan laporan permasalahan IT.
            </p>

            <ul>
                <li>Data digunakan untuk kepentingan operasional
                    SchoolCare.</li>
                <li>Password disimpan dalam bentuk hash.</li>
                <li>Informasi pribadi tidak boleh disebarluaskan
                    kepada pihak yang tidak berwenang.</li>
                <li>Akses database harus dibatasi sesuai kebutuhan.</li>
            </ul>

            <h3>4. Kebijakan Pengelolaan Tiket</h3>

            <p>
                Setiap pengguna wajib menyampaikan laporan secara
                jelas, benar, dan sesuai dengan permasalahan yang
                dialami.
            </p>

            <p>Status tiket dalam SchoolCare:</p>

            <ul>
                <li><b>Open:</b> Laporan baru dibuat.</li>
                <li><b>Assigned:</b> Laporan telah ditugaskan.</li>
                <li><b>In Progress:</b> Laporan sedang ditangani.</li>
                <li><b>Resolved:</b> Permasalahan telah diselesaikan.</li>
                <li><b>Closed:</b> Laporan telah ditutup.</li>
            </ul>

            <h3>5. Kebijakan Keamanan Akun</h3>

            <ul>
                <li>Pengguna wajib menjaga kerahasiaan password.</li>
                <li>Pengguna dilarang membagikan kredensial login.</li>
                <li>Sistem menerapkan pengelolaan sesi login.</li>
                <li>Pengguna disarankan logout setelah menggunakan
                    perangkat bersama.</li>
                <li>Pemulihan password harus melalui mekanisme
                    verifikasi yang ditentukan.</li>
            </ul>

            <h3>6. Kebijakan Penghapusan dan Pemulihan Data</h3>

            <p>
                Penghapusan data dilakukan sesuai kewenangan
                masing-masing role. SchoolCare menggunakan mekanisme
                Soft Delete untuk data tertentu.
            </p>

            <ul>
                <li>User hanya dapat mengelola penghapusan tiket miliknya
                    sesuai ketentuan sistem.</li>
                <li>Administrator memiliki kewenangan pengelolaan data.</li>
                <li>Pemulihan hanya dapat dilakukan selama data
                    masih tersedia.</li>
                <li>Penghapusan permanen tidak menjamin data dapat
                    dipulihkan kembali.</li>
            </ul>

            <h3>7. Kebijakan Keamanan Sistem</h3>

            <p>
                SchoolCare menerapkan prinsip keamanan yang mencakup:
            </p>

            <ul>
                <li>Authentication dan Authorization.</li>
                <li>Password Hashing.</li>
                <li>CSRF Protection.</li>
                <li>SQL Injection Prevention.</li>
                <li>XSS Prevention.</li>
                <li>Input Validation.</li>
                <li>Session Security.</li>
            </ul>

            <h3>8. Kebijakan Pemeliharaan Sistem</h3>

            <ul>
                <li>Database perlu dicadangkan secara berkala.</li>
                <li>Perubahan kode harus diperiksa sebelum diterapkan.</li>
                <li>Kesalahan sistem harus didokumentasikan.</li>
                <li>Pembaruan sistem harus menjaga integritas data.</li>
            </ul>

            <h3>9. Etika Penggunaan</h3>

            <p>Seluruh pengguna dilarang:</p>

            <ul>
                <li>Mengakses akun orang lain tanpa izin.</li>
                <li>Mencoba melewati sistem autentikasi.</li>
                <li>Mengubah data tanpa kewenangan.</li>
                <li>Membuat laporan palsu secara sengaja.</li>
                <li>Mengganggu operasional sistem.</li>
                <li>Menyebarkan informasi rahasia pengguna lain.</li>
            </ul>

            <h3>10. Perubahan Kebijakan</h3>

            <p>
                Kebijakan ini dapat diperbarui mengikuti perkembangan
                fitur, kebutuhan operasional, perubahan hak akses,
                serta peningkatan keamanan SchoolCare.
            </p>

            <div class="sc-policy-note">
                <b>Perhatian:</b>
                Dengan menyetujui kebijakan ini, pengguna menyatakan
                telah membaca dan memahami ketentuan penggunaan
                SchoolCare serta bersedia menggunakannya secara
                bertanggung jawab.
            </div>

        </div>

        <!-- FOOTER: both actions are POST + CSRF protected. -->
        <div class="sc-policy-footer">
            <form method="post" action="<?= e($policyAcceptUrl) ?>" id="scPolicyAcceptForm">
                <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                <input type="hidden" name="policy_version" value="<?= e(SCHOOL_CARE_POLICY_VERSION) ?>">

                <label class="sc-policy-checkbox">
                    <input type="checkbox" id="scPolicyCheckbox" name="policy_confirmed" value="1" required>
                    <span>
                        Saya telah membaca dan memahami seluruh
                        kebijakan penggunaan SchoolCare.
                    </span>
                </label>

                <div class="sc-policy-actions">
                    <button type="submit"
                            class="sc-policy-btn sc-policy-accept"
                            id="scPolicyAccept">
                        Setuju
                    </button>
                </div>
            </form>

            <form method="post" action="<?= e($policyLogoutUrl) ?>" id="scPolicyDeclineForm">
                <input type="hidden" name="csrf_token" value="<?= e(generate_csrf_token()) ?>">
                <div class="sc-policy-actions" style="justify-content:flex-start; margin-top:10px">
                    <button type="submit"
                            class="sc-policy-btn sc-policy-decline"
                            id="scPolicyDecline">
                        Tidak Setuju
                    </button>
                </div>
            </form>

            <div class="sc-policy-version">
                SchoolCare Policy Version <?= e(SCHOOL_CARE_POLICY_VERSION) ?> | 2026
            </div>
        </div>

    </div>

</div>

<script>
(function () {
    const modal = document.getElementById('schoolCarePolicy');
    const checkbox = document.getElementById('scPolicyCheckbox');
    const acceptButton = document.getElementById('scPolicyAccept');
    const declineForm = document.getElementById('scPolicyDeclineForm');

    if (!modal || !checkbox || !acceptButton || !declineForm) {
        return;
    }

    // Policy visibility is decided by the server from users.policy_accepted_version.
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';

    // With JavaScript, disable the button until the checkbox is selected.
    // Without JavaScript, the required checkbox still blocks form submission.
    acceptButton.disabled = !checkbox.checked;
    checkbox.addEventListener('change', function () {
        acceptButton.disabled = !checkbox.checked;
    });

    declineForm.addEventListener('submit', function (event) {
        const confirmed = window.confirm(
            'Anda tidak menyetujui kebijakan SchoolCare. Anda akan keluar dari akun. Lanjutkan?'
        );
        if (!confirmed) {
            event.preventDefault();
        }
    });
})();
</script>
