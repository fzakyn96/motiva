<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses MOTIVA — Portal DIGIO</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f3f4f6;
            color: #111827;
            padding: 1.25rem;
        }
        .card {
            max-width: 480px;
            width: 100%;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.06);
            text-align: center;
        }
        .badge {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 1rem;
        }
        .badge-warn { background: #fef3c7; color: #92400e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        h1 { font-size: 1.25rem; margin: 0 0 0.75rem 0; }
        p { font-size: 0.92rem; line-height: 1.55; color: #4b5563; margin: 0 0 1.5rem 0; }
        .btn {
            display: inline-block;
            background: #d97706;
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            padding: 0.7rem 1.4rem;
            border-radius: 0.5rem;
        }
        .btn:hover { background: #b45309; }
        .meta { margin-top: 1.25rem; font-size: 0.78rem; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="card">
        @if ($reason === 'unregistered')
            <span class="badge badge-danger">Akun Belum Terdaftar</span>
            <h1>Akun DIGIO Belum Terdaftar di MOTIVA</h1>
            <p>
                Username DIGIO Anda (<strong>{{ $username ?: '-' }}</strong>) terverifikasi aktif di portal DIGIO,
                namun belum terdaftar pada aplikasi <strong>MOTIVA</strong>.
                <br><br>
                Silakan hubungi <strong>Superadmin MOTIVA</strong> untuk mendaftarkan akun dan hak akses Anda.
            </p>
        @elseif ($reason === 'invalid-session')
            <span class="badge badge-warn">Sesi DIGIO Berakhir</span>
            <h1>Sesi DIGIO Tidak Valid atau Berakhir</h1>
            <p>
                Sesi login DIGIO Anda sudah berakhir atau tidak ditemukan di server.
                Silakan login ulang melalui portal <strong>DIGIO</strong> untuk mengakses MOTIVA.
            </p>
        @else
            <span class="badge badge-warn">Akses Melalui Portal DIGIO</span>
            <h1>Silakan Akses Melalui Portal DIGIO</h1>
            <p>
                Aplikasi <strong>MOTIVA</strong> terhubung dengan autentikasi SSO <strong>DIGIO</strong>.
                Silakan login terlebih dahulu di portal DIGIO untuk membuka aplikasi ini.
            </p>
        @endif

        <a href="{{ $portalUrl }}" target="_top" class="btn">
            Buka Portal DIGIO
        </a>

        <div class="meta">MOTIVA • PT Permata Karya Jasa</div>
    </div>
</body>
</html>
