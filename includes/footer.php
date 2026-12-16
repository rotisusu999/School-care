<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - GLOBAL FOOTER
|--------------------------------------------------------------------------
| Pasangan includes/header.php.
| Panggil setelah seluruh konten halaman selesai.
|--------------------------------------------------------------------------
*/
// require_login() refreshes this value from the users table before the page
// content is rendered. Do not show the consent modal again after acceptance.
$footerPolicyAcceptedVersion = $_SESSION['policy_accepted_version'] ?? null;
$footerHasAuthenticatedUser = function_exists('current_user_id')
    && current_user_id() !== null;

if (
    $footerHasAuthenticatedUser &&
    $footerPolicyAcceptedVersion !== SCHOOL_CARE_POLICY_VERSION
) {
    require_once __DIR__ . '/policy_modal.php';
}
?>

    </div><!-- /.main-wrapper -->

</div><!-- /.app-layout -->


<script>
(() => {

    const layout = document.querySelector('.app-layout');
    const toggle = document.getElementById('sidebarToggle');
    const overlay = document.getElementById('sidebarOverlay');

    if (!layout || !toggle || !overlay) {
        return;
    }

    const setSidebarOpen = (isOpen) => {

        layout.classList.toggle(
            'sidebar-open',
            isOpen
        );

        document.body.classList.toggle(
            'sc-sidebar-open',
            isOpen
        );

        toggle.setAttribute(
            'aria-expanded',
            String(isOpen)
        );

        toggle.setAttribute(
            'aria-label',
            isOpen ? 'Tutup navigasi' : 'Buka navigasi'
        );

        overlay.setAttribute(
            'aria-hidden',
            String(!isOpen)
        );
    };

    toggle.addEventListener('click', () => {

        setSidebarOpen(
            !layout.classList.contains('sidebar-open')
        );

    });

    overlay.addEventListener('click', () => {
        setSidebarOpen(false);
    });

    document.addEventListener('keydown', (event) => {

        if (event.key === 'Escape') {
            setSidebarOpen(false);
        }

    });

    // Tutup drawer setelah pengguna memilih navigasi.
    document.querySelectorAll('#sidebar a').forEach((link) => {

        link.addEventListener('click', () => {
            setSidebarOpen(false);
        });

    });

    // Pastikan drawer tertutup saat layar kembali ke desktop.
    window.addEventListener('resize', () => {

        if (window.innerWidth > 900) {
            setSidebarOpen(false);
        }

    });

})();
</script>

</body>
</html>