<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - DELETE SECURITY TEST
| ADMIN ONLY - TEMPORARY TEST PAGE
|--------------------------------------------------------------------------
*/

// Dependencies
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

// Authorization
require_role('admin');

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delete Security Test | School Care</title>
</head>

<body>

    <h1>School Care - Delete Security Test</h1>

    <p>
        Halaman pengujian keamanan fitur penghapusan tiket.
    </p>

    <hr>

    <!-- INVALID CSRF TEST -->

    <h2>1. Invalid CSRF Test</h2>

    <p>
        Expected result: HTTP 403 Forbidden.
    </p>

    <form
        method="POST"
        action="/school-care/tickets/delete.php"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="invalid-token"
        >

        <input
            type="hidden"
            name="ticket_id"
            value="11"
        >

        <button type="submit">
            Test Invalid CSRF
        </button>

    </form>

    <hr>

    <!-- DOUBLE DELETE TEST -->

    <h2>2. Double Delete Test</h2>

    <p>
        Ticket ID 11 has already been soft-deleted.
    </p>

    <p>
        Expected result: already_deleted.
    </p>

    <form
        method="POST"
        action="/school-care/tickets/delete.php"
    >

        <?= csrf_field() ?>

        <input
            type="hidden"
            name="ticket_id"
            value="11"
        >

        <button type="submit">
            Test Double Delete
        </button>

    </form>

</body>
</html>
