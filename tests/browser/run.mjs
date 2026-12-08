import assert from 'node:assert/strict';
import { spawn, execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { access, mkdir, mkdtemp, readFile, writeFile } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import { Chrome } from './chrome.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const server = path.join(root, 'Motifnesia-Server');
const client = path.join(root, 'Motifnesia-Client-Web');
const artifacts = await mkdtemp(path.join(tmpdir(), 'motifnesia-browser-'));
const database = path.join(artifacts, 'browser-test.sqlite');
const processes = [];
const chrome = new Chrome(path.join(artifacts, 'chrome'));
const password = 'motifnesia-browser-test';
const procurementOnly = process.argv.includes('--procurement-only');

try {
    await chrome.send('Browser.getVersion');
    await access(path.join(client, 'public/build/manifest.json'));
    const apiOrigin = await localOrigin();
    const webOrigin = await localOrigin();

    await writeFile(database, '', { flag: 'wx' });
    const serverEnv = await appEnv('server', apiOrigin);
    serverEnv.ASSET_URL = apiOrigin;
    serverEnv.MOTIFNESIA_WORKFLOW_STORE = 'file';
    serverEnv.MIDTRANS_SERVER_KEY = '';
    serverEnv.MIDTRANS_CLIENT_KEY = '';
    serverEnv.MIDTRANS_SIGNATURE_SECRET_KEY = '';

    const clientEnv = await appEnv('client', webOrigin);
    clientEnv.MOTIFNESIA_API_URL = apiOrigin + '/api/v1';
    clientEnv.MOTIFNESIA_MEDIA_URL = apiOrigin;
    clientEnv.SESSION_COOKIE = 'motifnesia_browser_test';
    clientEnv.SESSION_ENCRYPT = 'true';

    const fixtureScript = fileURLToPath(new URL('fixtures.php', import.meta.url));
    php(server, serverEnv, [fixtureScript, '--check']);
    php(server, serverEnv, ['artisan', 'migrate', '--force', '--quiet']);
    php(server, serverEnv, [fixtureScript]);

    launch(server, serverEnv, apiOrigin);
    launch(client, clientEnv, webOrigin);
    await waitFor(async () => (await fetch(apiOrigin + '/up')).ok, 'health check server');
    await waitFor(async () => (await fetch(webOrigin + '/up')).ok, 'health check client');

    const { targetId } = await chrome.send('Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await chrome.send('Target.attachToTarget', { targetId, flatten: true });
    const command = (method, params) => chrome.send(method, params, sessionId);
    await command('Page.enable');
    await command('Network.enable');

    const evaluate = async (expression) => {
        const { result, exceptionDetails } = await command('Runtime.evaluate', {
            expression, awaitPromise: true, returnByValue: true, userGesture: true,
        });
        assert(!exceptionDetails, exceptionDetails?.exception?.description ?? exceptionDetails?.text);
        return result.value;
    };
    const pathname = async (expected) => {
        try {
            await waitFor(
                () => evaluate(`location.pathname === ${JSON.stringify(expected)} && document.readyState === 'complete'`),
                'halaman '+expected,
            );
        } catch (error) {
            const current = await evaluate('location.pathname + " (" + document.readyState + ")"');
            throw new Error(`${error.message} Halaman yang terbuka: ${current}.`, { cause: error });
        }
    };
    const go = async (endpoint, target = endpoint) => {
        const result = await command('Page.navigate', { url: webOrigin + endpoint });
        // Chrome can report ERR_ABORTED when another navigation follows a redirect.
        assert(!result.errorText || result.errorText === 'net::ERR_ABORTED', `${endpoint}: ${result.errorText}`);
        await pathname(target);
    };
    const click = (selector) => evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`);
    const fill = (selector, value) => evaluate(
        `document.querySelector(${JSON.stringify(selector)}).value = ${JSON.stringify(value)}`,
    );
    const contains = (text) => waitFor(
        () => evaluate(`document.body.innerText.includes(${JSON.stringify(text)})`),
        'teks '+text,
    );
    const screenshot = async (name) => {
        const { data } = await command('Page.captureScreenshot', { format: 'png' });
        await writeFile(path.join(artifacts, name + '.png'), Buffer.from(data, 'base64'));
    };
    const login = async (username, landing) => {
        await command('Network.clearBrowserCookies');
        await go('/login');
        await fill('#username', username);
        await fill('#loginPassword', password);
        await click('form[action$="/login"] button[type="submit"]');
        await pathname(landing);
    };
    const dbValue = (query) => execFileSync('php', [
        '-r', 'echo (new PDO("sqlite:".$argv[1]))->query($argv[2])->fetchColumn();', database, query,
    ], { encoding: 'utf8' });

    async function verifyCheckoutAndRoles() {
        await go('/', '/homePage');
        await contains('Batik Browser Test');
        await go('/cart', '/login');
        await login('customer', '/homePage');
        await go('/products/1');
        await click('.size-btn[data-size="M"][data-sleeve="panjang"]');
        await click('#btnAddToCart');
        await waitFor(() => dbValue('select qty from shopping_card') === '1', 'produk masuk keranjang');
        await go('/cart');
        await contains('Lengan Panjang');
        assert.equal(await evaluate('document.querySelector(".cart-size option[value=L]").disabled'), true);
        const changeVariant = (selector, value) => evaluate(`
            (() => {
                const dropdown = document.querySelector(${JSON.stringify(selector)});
                dropdown.value = ${JSON.stringify(value)};
                dropdown.dispatchEvent(new Event('change', { bubbles: true }));
            })()
        `);
        await click('.item-checkbox');
        assert.equal(await evaluate('document.querySelector("[data-original-item-total]").textContent.trim()'), 'Rp 200.000');
        assert.equal(await evaluate('document.querySelector("[data-item-total]").textContent.trim()'), 'Rp 150.000');
        await click('.btn-qty-plus');
        await waitFor(() => evaluate('document.querySelector("#total-display").textContent === "Rp 300.000"'), 'subtotal terpilih mengikuti jumlah barang');
        assert.equal(await evaluate('document.querySelector("[data-original-item-total]").textContent.trim()'), 'Rp 400.000');
        assert.equal(await evaluate('document.querySelector("[data-item-total]").textContent.trim()'), 'Rp 300.000');
        await click('.btn-qty-minus');
        await waitFor(() => evaluate('document.querySelector("#total-display").textContent === "Rp 150.000"'), 'subtotal kembali ke satu barang');
        await changeVariant('.cart-sleeve', 'pendek');
        await waitFor(() => dbValue('select jenis_lengan from shopping_card') === 'pendek', 'jenis lengan diperbarui');
        await waitFor(() => evaluate('document.querySelector(".cart-size option[value=L]")?.disabled === false && document.querySelector(".item-checkbox").checked'), 'opsi ukuran dan pilihan item lengan pendek');
        assert.equal(await evaluate('document.querySelector(".item-checkbox").checked'), true);
        await changeVariant('.cart-size', 'L');
        await waitFor(() => dbValue('select ukuran from shopping_card') === 'L', 'ukuran diperbarui');
        await waitFor(() => evaluate('document.querySelector(".cart-size option[value=L]")?.defaultSelected && document.querySelector(".item-checkbox").checked'), 'ukuran baru dan pilihan item dirender');
        await changeVariant('.cart-sleeve', 'panjang');
        await waitFor(() => evaluate('document.querySelector(".cart-sleeve option[value=panjang]")?.defaultSelected && document.querySelector(".item-checkbox").checked'), 'lengan, ukuran, dan pilihan item selesai dimuat');
        assert.equal(await evaluate('document.querySelector(".cart-size").value'), 'M');

        await click('form[action$="/cart/checkout"] button[type="submit"]');
        await pathname('/checkout');
        assert.equal(await evaluate('document.querySelectorAll("[data-original-item-total]").length'), 1);
        assert.equal(await evaluate('document.querySelector("[data-original-item-total]").textContent.trim()'), 'Rp 200.000');
        assert.equal(await evaluate('document.querySelector("[data-item-total]").textContent.trim()'), 'Rp 150.000');
        await click('#checkout-add-address');
        await waitFor(() => evaluate('document.querySelector("#checkout-address-dialog").open'), 'modal alamat checkout');
        for (const [selector, value] of Object.entries({
            '#addressLabel': 'Kantor', '#recipientName': 'Penerima Uji', '#addressPhone': '081234567891',
            '#addressLineInput': 'Jalan Tenun Nomor 77', '#addressCity': 'Yogyakarta',
            '#addressProvince': 'DIY', '#addressPostal': '55111',
        })) {
            await fill(selector, value);
        }
        await click('#checkout-address-form button[type="submit"]');
        await waitFor(() => evaluate('document.querySelectorAll("#checkout-addresses input").length === 2'), 'alamat baru tersimpan');
        assert.equal(await evaluate('document.querySelector("#checkout-addresses input:checked").value'), '2');
        await click('input[name="metode_pengiriman"][value="1"]');
        const checkoutTotal = await evaluate('document.querySelector("#total_display").textContent.replace(/[^0-9]/g, "")');
        assert.deepEqual(await evaluate(`
            Array.from(document.querySelectorAll('input[name="metode_pembayaran"]'), input => input.labels[0].textContent.trim())
        `), ['Mandiri Bill Payment', 'QRIS']);
        await click('input[name="metode_pembayaran"]');
        await click('#btn_bayar');
        await pathname('/payment');
        const deadlineMatchesCheckout = await evaluate(`
            (() => {
                const deadline = Date.parse(document.querySelector('time[datetime]').dateTime);
                const remaining = deadline - Date.now();
                return remaining <= 1439 * 60000 && remaining > (1439 * 60000 - 30000);
            })()
        `);
        assert(deadlineMatchesCheckout, 'Tenggat harus 23 jam 59 menit setelah checkout.');
        await contains('Lengan Panjang · Ukuran M · 1 pcs');
        assert.equal(await evaluate('document.querySelector("#payment_number, #payment_proof") === null'), true);
        assert.equal(dbValue('select payment_status from orders where id=1'), 'pending');
        assert.equal(dbValue('select cast(total_bayar as integer) from orders where id=1'), checkoutTotal);
        assert.equal(dbValue('select midtrans_channel from orders where id=1'), 'echannel');
        assert.equal(dbValue('select midtrans_snap_token from orders where id=1'), '');
        assert.match(dbValue('select alamat from orders where id=1'), /Jalan Tenun Nomor 77/);
        assert.equal(dbValue("select jenis_lengan from order_items where order_id=1"), 'panjang');
        assert.equal(dbValue("select stok from product_size_stocks where produk_id=1 and jenis_lengan='panjang'"), '6');
        assert.equal(dbValue("select reserved_qty from product_size_stocks where produk_id=1 and jenis_lengan='panjang'"), '1');
        assert.equal(dbValue("select stok from warehouse_stocks where produk_id=1 and jenis_lengan='panjang'"), '7');
        assert.equal(dbValue("select stok from product_size_stocks where produk_id=1 and ukuran='M' and jenis_lengan='pendek'"), '10');
        await screenshot('ringkasan-pembayaran');

        await contains('Pembayaran Sandbox belum tersedia.');
        await go('/profile');
        await click('form[action$="/logout"] button[type="submit"]');
        await pathname('/login');
        await go('/profile', '/login');
        console.log('Lulus: varian keranjang, alamat checkout, dua metode Midtrans, dan reservasi stok sebelum pembayaran.');

        await login('finance', '/admin/payments');
        await contains('Mandiri Bill Payment');
        assert.equal(await evaluate(`document.querySelector('.payment-dropdown, [aria-label="Update Pembayaran"]') === null`), true);
        await go('/admin/refunds');
        await contains('Belum ada refund retur');
        await login('kasir', '/admin/order-status');
        assert.equal(await evaluate('document.querySelector("[data-next-status]")'), null);
        await go('/admin/memberships');
        await contains('Program, Member & Poin');
        const forbidden = await evaluate(`fetch('/admin/order-status/1/payment-proof', {
            headers: { Accept: 'application/json' }
        }).then(response => response.status)`);
        assert.equal(forbidden, 403);
        assert.equal(await evaluate(`fetch('/admin/product-management').then(response => response.status)`), 403);
        await login('owner', '/admin/product-management');
        assert.equal(await evaluate(`fetch('/admin/suppliers').then(response => response.status)`), 404);
        assert.equal(await evaluate('document.querySelector(".motif-showcase") === null'), true);
        await click('.edit-button');
        await waitFor(() => evaluate('getComputedStyle(document.getElementById("editProductModal")).display === "flex"'), 'modal edit produk');
        await click('#modalClose');
        assert.equal(await evaluate('getComputedStyle(document.getElementById("editProductModal")).display'), 'none');
        await go('/admin/products/create');
        assert.equal(await evaluate('document.querySelectorAll("input.variant-stock-input").length'), 8);
        assert.equal(await evaluate('document.querySelector("select[name=ukuran]")'), null);
        await contains('Lengan Pendek');
        await contains('Lengan Panjang');
        console.log('Lulus: akses finance, pembatasan kasir, dan akses produk untuk owner.');
    }

    async function verifyFulfillment() {
        // SQLite fixture for a checkout whose Midtrans payment has already settled.
        dbValue("update orders set payment_status='verified', paid_at=CURRENT_TIMESTAMP, delivery_status_id=2 where id=1 returning id");
        await login('gudang', '/admin/warehouse');
        await go('/admin/packing');
        await click('[data-next-status="3"]');
        await contains('Unggah bukti untuk mengirim');
        assert.equal(await evaluate('document.querySelector("[data-next-status]")'), null);
        await click('[data-shipment-order="1"]');
        assert.equal(await evaluate('document.querySelector("dialog[open] [name=recipient_name]").value'), 'Penerima Uji');
        await fill('dialog[open] [name=carrier]', 'Ekspedisi Uji');
        const packagePhoto = path.join(artifacts, 'foto-paket-uji.png');
        await writeFile(packagePhoto, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/k9sAAAAASUVORK5CYII=', 'base64'));
        await selectFiles('dialog[open] input[type=file]', [packagePhoto]);
        await click('dialog[open] button[type=submit]');
        await contains('Tandai Dikirim');
        await click('[data-shipment-order="1"]');
        await click('dialog[open] [data-edit-shipment]');
        await fill('dialog[open] [name=tracking_number]', 'RESI-BROWSER');
        await click('dialog[open] button[type=submit]');
        await waitFor(() => dbValue('select tracking_number from order_shipments') === 'RESI-BROWSER', 'resi tersimpan');
        await waitFor(() => evaluate(`!document.querySelector('dialog[open]') && Boolean(document.querySelector('[data-next-status="4"]'))`), 'tabel pengiriman dimuat ulang');
        await click('[data-next-status="4"]');
        await contains('Tandai Sampai');
        assert.equal(dbValue("select stok from warehouse_stocks where produk_id=1 and jenis_lengan='panjang'"), '6');
        await click('[data-next-status="5"]');
        await waitFor(() => dbValue('select delivery_status_id from orders where id=1') === '5', 'Gudang mencatat Sampai');
        assert.equal(dbValue('select customer_confirmed_at is null from orders where id=1'), '1');

        await login('kasir', '/admin/order-status');
        await click('[data-shipment-order="1"]');
        await contains('RESI-BROWSER');
        assert.equal(await evaluate('document.querySelector("dialog[open] [data-edit-shipment], [data-next-status]")'), null);

        await login('customer', '/homePage');
        await go('/transaction/success/1');
        await contains('Belum dikonfirmasi');
        await contains('RESI-BROWSER');
        const proofImage = 'img[alt="Foto bukti pengiriman paket"]';
        await evaluate(`document.querySelector(${JSON.stringify(proofImage)}).scrollIntoView()`);
        await waitFor(() => evaluate(`document.querySelector(${JSON.stringify(proofImage)}).naturalWidth > 0`), 'foto bukti dapat dimuat pemilik pesanan');
        await click('form[action$="/confirm-arrived"] button');
        await contains('Sudah dikonfirmasi');
        assert.equal(dbValue('select count(*) from order_status_history where order_id=1 and delivery_status_id=5'), '1');
        await screenshot('konfirmasi-penerimaan');
        console.log('Lulus: akses Gudang, unggah dan edit bukti, stok fisik, baca bukti oleh Kasir, dan konfirmasi pelanggan.');
    }

    const selectFiles = async (selector, files) => {
        await waitFor(async () => {
            const { result } = await command('Runtime.evaluate', {
                expression: `document.querySelector(${JSON.stringify(selector)})`,
            });
            if (!result.objectId) return false;
            await command('DOM.setFileInputFiles', { objectId: result.objectId, files });
            await command('Runtime.releaseObject', { objectId: result.objectId });
            return true;
        }, 'input foto '+selector);
    };

    async function verifyReturns() {
        const firstPhoto = path.join(artifacts, 'foto-paket-uji.png');
        const secondPhoto = path.join(artifacts, 'foto-detail-uji.png');
        await writeFile(secondPhoto, await readFile(firstPhoto));
        await go('/returns/create/1');
        await contains('Ajukan Retur Produk');
        assert.equal(await evaluate('document.querySelector("[name=action_type]")'), null);
        await fill('#return-reason', 'Barang rusak/cacat');
        await fill('#return-description', 'Keterangan retur uji browser');
        await selectFiles('#return-photos', [firstPhoto, secondPhoto]);
        await click('form[action$="/returns"] button[type=submit]');
        await pathname('/returns');
        await contains('Menunggu tinjauan Kasir');
        assert.equal(dbValue('select count(*) from return_photos'), '2');

        await login('kasir', '/admin/order-status');
        await go('/admin/returns');
        await contains('Stok sistem varian asli');
        await click('[data-return-gallery]');
        await waitFor(() => evaluate('document.querySelector("dialog[open] [data-gallery-image]").naturalWidth > 0'), 'foto pertama dapat dimuat');
        await click('[data-gallery-next]');
        await waitFor(() => evaluate('document.querySelector("[data-gallery-position]").textContent === "2 / 2"'), 'pindah ke foto kedua');
        assert.equal(await evaluate(`
            (() => {
                const zoom = document.querySelector('[data-gallery-zoom]');
                const image = document.querySelector('[data-gallery-image]');
                const width = image.clientWidth;
                zoom.value = 200;
                zoom.dispatchEvent(new Event('input'));
                return image.clientWidth > width;
            })()
        `), true);
        await screenshot('galeri-retur');
        await click('#return-proof-gallery form[method=dialog] button');
        await click('button[value=approve]');
        await contains('Disetujui, menunggu bukti pengiriman');
        assert.equal(dbValue("select count(*) from stock_movements where movement_type='return_reserved'"), '1');

        await login('customer', '/homePage');
        await go('/returns');
        await selectFiles('input[name=courier_photo]', [firstPhoto]);
        await click('form[action$="/courier-proof"] button');
        await contains('Menunggu pemeriksaan Gudang');

        await login('gudang', '/admin/warehouse');
        await go('/admin/return-inspections');
        await contains('Catat Penerimaan dan Pemeriksaan');
        await fill('[name=inspection_note]', 'Kondisi barang sesuai bukti');
        await fill('[name=result]', 'accept');
        await click('form[action$="/inspect"] button');
        await contains('Catat Pengiriman Produk Pengganti');
        await contains('Jalan Tenun Nomor 77');
        await fill('[name=replacement_carrier]', 'Ekspedisi Uji');
        await fill('[name=replacement_tracking_number]', 'RETUR-BROWSER');
        await click('form[action$="/dispatch"] button');
        await contains('Produk pengganti dikirim');
        assert.equal(dbValue("select count(*) from stock_movements where movement_type='return_dispatched'"), '1');
        await login('customer', '/homePage');
        await go('/returns');
        await contains('RETUR-BROWSER');
        await screenshot('riwayat-retur');
        console.log('Lulus: formulir retur, dua foto privat dan zoom, tinjauan Kasir, pemeriksaan serta pengiriman pengganti oleh Gudang.');
    }

    async function approveReturnWithoutOriginal(size) {
        const photo = path.join(artifacts, 'foto-paket-uji.png');
        // Add a delivered order line whose original variant is out of stock.
        const itemId = dbValue(`insert into order_items (order_id, produk_id, nama_produk, ukuran, jenis_lengan, qty, harga, subtotal)
            select order_id, produk_id, nama_produk, '${size}', jenis_lengan, 1, harga, harga from order_items where id=1 returning id`);
        await go('/returns/create/' + itemId);
        await fill('#return-reason', 'Barang rusak/cacat');
        await selectFiles('#return-photos', [photo]);
        await click('form[action$="/returns"] button[type=submit]');
        await pathname('/returns');
        await contains('Menunggu tinjauan Kasir');
        await login('kasir', '/admin/order-status');
        await go('/admin/returns');
        await contains('Setujui & Kirim Opsi Penukaran atau Refund');
        await click('button[value=approve]');
        await contains('Menunggu pilihan pelanggan');
        await contains('Opsi penyelesaian sudah dikirim');
        await login('customer', '/homePage');
        await go('/returns');
    }

    async function verifyRefund() {
        const photo = path.join(artifacts, 'foto-paket-uji.png');
        await approveReturnWithoutOriginal('XL');
        await contains('produk lain dengan harga yang sama sedang tidak tersedia');
        await evaluate('window.confirm = () => true');
        await click('form[action$="/resolution"] button');
        await contains('Disetujui, menunggu bukti pengiriman');
        await selectFiles('input[name=courier_photo]', [photo]);
        await click('form[action$="/courier-proof"] button');
        await contains('Menunggu pemeriksaan Gudang');
        await login('gudang', '/admin/warehouse');
        await go('/admin/return-inspections');
        await fill('[name=inspection_note]', 'Retur sesuai bukti uji');
        await fill('[name=result]', 'accept');
        await click('form[action$="/inspect"] button');
        await contains('Menunggu pengembalian dana');
        await login('finance', '/admin/payments');
        await go('/admin/refunds');
        await contains('Catat Bukti Transfer');
        const date = dbValue("select date(received_at, '+7 hours') from returns where return_stage='processing_refund'");
        await fill('[name=refunded_at]', date);
        await fill('[name=refund_reference]', 'REFUND-BROWSER');
        await selectFiles('[name=refund_proof]', [photo]);
        await click('form[action*="/admin/refunds/"] button');
        await contains('Dana dikembalikan');
        await login('customer', '/homePage');
        await go('/returns');
        await contains('REFUND-BROWSER');
        await click('[data-return-gallery][data-photos*="/refund"]');
        await waitFor(() => evaluate('document.querySelector("dialog[open] [data-gallery-image]").naturalWidth > 0'), 'foto bukti refund terbuka');
        await screenshot('bukti-refund');
        console.log('Lulus: opsi refund saat stok kosong, unggah bukti transfer Finance, dan bukti tampil di akun pelanggan.');
    }

    async function verifySamePriceChoice() {
        const replacementId = dbValue(`insert into produk (nama_produk, harga, kategori, is_active)
            select 'Batik Pengganti Seharga', coalesce(harga_diskon, harga), kategori, 1 from produk where id=1 returning id`);
        const variantId = dbValue(`insert into product_size_stocks (produk_id, jenis_lengan, ukuran, stok)
            values (${replacementId}, 'pendek', 'M', 2) returning id`);
        dbValue(`insert into warehouse_stocks (produk_id, jenis_lengan, ukuran, stok)
            values (${replacementId}, 'pendek', 'M', 2) returning id`);

        await approveReturnWithoutOriginal('S');
        await contains('Pilih Pengembalian Dana');
        await click('button[aria-haspopup=dialog][data-return-options]');
        await contains('Batik Pengganti Seharga');
        await click(`dialog[open] [name=variant_id][value="${variantId}"]`);
        await click('dialog[open] form[action$="/resolution"] button');
        await contains('Disetujui, menunggu bukti pengiriman');
        assert.equal(dbValue(`select reserved_qty from product_size_stocks where id=${variantId}`), '1');
        console.log('Lulus: persetujuan saat stok asli habis menampilkan dua opsi pelanggan, lalu produk seharga dapat dipilih.');
    }

    async function verifyMembership() {
        await go('/membership');
        await contains('Level membership gratis');
        await fill('form[action$="/membership/register"] [name=phone]', '081234567891');
        await click('form[action$="/membership/register"] button[type=submit]');
        await contains('Membership berhasil diaktifkan.');

        await login('kasir', '/admin/order-status');
        await go('/admin/memberships');
        await click('a[href$="/admin/membership-program"]');
        await contains('Paket berbayar');
        const planForm = 'form[action$="/membership-program/plans/1"]';
        await fill(planForm + ' [name=price]', '32000');
        await click(planForm + ' button');
        await contains('Paket membership diperbarui.');

        await login('customer', '/homePage');
        await go('/membership');
        await contains('Rp32.000 untuk 30 hari');
        await click('form[action$="/membership/plans/1/buy"] button');
        await contains('Pembayaran Premium');
        await contains('Pembayaran Midtrans Sandbox belum tersedia.');
        assert.equal(dbValue('select total_bayar from membership_purchases'), '32000');
        console.log('Lulus: pendaftaran gratis, pengaturan paket oleh Kasir, dan pembelian paket dengan harga terbaru di Web.');
    }

    async function verifyMemberPrices() {
        dbValue("update users set total_spending=2000000 where name='customer' returning id");
        dbValue(`update membership_purchases set payment_status='verified', paid_at=current_timestamp,
            starts_at=datetime('now','-1 day'), ends_at=datetime('now','+29 days') returning id`);
        dbValue('update produk set harga=180000, harga_diskon=null, diskon_persen=0 where id=1 returning id');

        await go('/products/1');
        await click('.size-btn[data-size="M"][data-sleeve="panjang"]');
        await click('#btnAddToCart');
        await waitFor(() => dbValue('select qty from shopping_card') === '1', 'produk masuk ke keranjang member');
        await go('/cart');
        await click('.item-checkbox');
        const readPrice = (selector) => evaluate(`document.querySelector(${JSON.stringify(selector)}).textContent.trim()`);
        assert.equal(await readPrice('del[data-original-item-total]'), 'Rp 180.000');
        assert.equal(await evaluate('getComputedStyle(document.querySelector("del[data-original-item-total]")).textDecorationLine'), 'line-through');
        assert.equal(await evaluate('document.querySelector("[data-item-price-comparison]").hidden'), false);
        assert.equal(await readPrice('[data-item-total]'), 'Rp 167.400');
        assert.equal(await readPrice('#total-display'), 'Rp 167.400');

        await click('.btn-qty-plus');
        await waitFor(() => readPrice('#total-display').then(total => total === 'Rp 334.800'), 'subtotal member mengikuti jumlah barang');
        assert.equal(await readPrice('del[data-original-item-total]'), 'Rp 360.000');
        await click('form[action$="/cart/checkout"] button[type="submit"]');
        await pathname('/checkout');
        assert.equal(await readPrice('del[data-original-item-total]'), 'Rp 360.000');
        assert.equal(await evaluate('getComputedStyle(document.querySelector("del[data-original-item-total]")).textDecorationLine'), 'line-through');
        assert.equal(await readPrice('[data-item-total]'), 'Rp 334.800');
        assert.equal(await readPrice('#subtotal_display'), 'Rp 334.800');
        await click('input[name="metode_pengiriman"][value="1"]');
        assert.equal(await readPrice('#total_display'), 'Rp 354.800');
        await click('input[name="metode_pembayaran"]');
        await click('#btn_bayar');
        await pathname('/payment');
        assert.equal(dbValue('select cast(total_bayar as integer) from orders order by id desc limit 1'), '354800');
        console.log('Lulus: harga asli tercoret, harga setelah diskon member, dan total checkout sesuai nominal pesanan.');
    }

    async function verifyProcurement() {
        await login('gudang', '/admin/warehouse');
        await command('Emulation.setDeviceMetricsOverride', {
            width: 1440, height: 900, deviceScaleFactor: 1, mobile: false,
        });
        assert.equal(await evaluate(`fetch('/admin/suppliers').then(response => response.status)`), 404);
        await go('/admin/warehouse-reports');
        await contains('Saldo Stok Saat Ini');
        await go('/admin/warehouse-reports?tab=procurements', '/admin/warehouse-reports');
        await contains('Purchase Order');
        await go('/admin/return-inspections');
        await contains(procurementOnly ? 'Belum ada retur yang sudah mengirim bukti' : 'Produk pengganti dikirim');

        const system = () => Number(dbValue("select stok from product_size_stocks where produk_id=1 and ukuran='M' and jenis_lengan='pendek'"));
        const warehouse = () => Number(dbValue("select stok from warehouse_stocks where produk_id=1 and ukuran='M' and jenis_lengan='pendek'"));
        const longSystem = () => Number(dbValue("select stok from product_size_stocks where produk_id=1 and ukuran='M' and jenis_lengan='panjang'"));
        const longWarehouse = () => Number(dbValue("select stok from warehouse_stocks where produk_id=1 and ukuran='M' and jenis_lengan='panjang'"));
        const heldLong = Number(dbValue("select reserved_qty from product_size_stocks where produk_id=1 and ukuran='M' and jenis_lengan='panjang'"));
        const initialSystem = system();
        const initialWarehouse = warehouse();
        const initialLongSystem = longSystem();
        const initialLongWarehouse = longWarehouse();

        await chrome.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: artifacts });
        await go('/admin/stock-procurements/create');
        assert.equal(await evaluate('document.querySelector(\'[name="supplier_id"]\') === null'), true);
        assert.equal(await evaluate(`Boolean(document.querySelector('.procurement-product-row')
            .compareDocumentPosition(document.getElementById('procurementNote')) & Node.DOCUMENT_POSITION_FOLLOWING)`), true);
        for (const [sleeve, qty] of Object.entries({ pendek: '5', panjang: '3' })) {
            const selector = `[name="items[1][${sleeve}][qty_m]"]`;
            await fill(selector, qty);
            await evaluate(`document.querySelector(${JSON.stringify(selector)})
                .dispatchEvent(new Event('input', { bubbles: true }))`);
        }
        await fill('[name="items[1][pendek][unit_cost]"]', '70000');
        await fill('#procurementNote', 'Isi ulang koleksi batik');
        assert.equal(await evaluate('document.getElementById("procurementGrandTotal").textContent'), '8');
        assert.equal(await evaluate('document.getElementById("createProcurement").textContent.trim()'), 'Buat Pengadaan');
        await click('#createProcurement');
        await pathname('/admin/stock-procurements');
        await contains('Pengadaan berhasil dibuat.');
        assert.equal(dbValue('select supplier_id is null from stock_procurements where id=1'), '1');
        assert.equal(dbValue('select sum(total_qty) from stock_procurement_items where stock_procurement_id=1'), '8');
        assert.deepEqual(await evaluate('Array.from(document.querySelectorAll("th[scope=col]"), th => th.textContent.trim())'),
            ['No.', 'Waktu Pengadaan', 'Total Qty', 'Status', 'Aksi', 'Dokumen PO']);
        assert.equal(await evaluate(`!window.gsap && !window.Lenis &&
            !document.getElementById('three-admin-canvas') &&
            getComputedStyle(document.querySelector('tbody tr')).animationName === 'none'`), true);
        assert.deepEqual(await evaluate('Array.from(document.querySelectorAll("[data-procurement-status] option"), option => option.text.trim())'),
            ['Pending', 'Dikonfirmasi', 'Diantar', 'Diterima']);
        assert.equal(await evaluate('document.querySelector("[data-procurement-status]").value'), 'pending');
        const applyButton = 'form[action$="/apply-stock"] button[type="submit"]';
        assert.equal(await evaluate(`document.querySelector(${JSON.stringify(applyButton)}).disabled`), true);

        const purchaseOrder = path.join(artifacts, 'purchase-order-1.pdf');
        await assert.rejects(access(purchaseOrder), { code: 'ENOENT' });
        const previewLink = 'a[aria-label^="Review PDF"]';
        const previewUrl = await evaluate(`document.querySelector(${JSON.stringify(previewLink)}).href`);
        const preview = await evaluate(`fetch(${JSON.stringify(previewUrl)}).then(async response => {
            const blob = await response.blob();
            return {
                disposition: response.headers.get('Content-Disposition'),
                signature: await blob.slice(0, 5).text(),
            };
        })`);
        assert.equal(preview.disposition, 'inline; filename="purchase-order-1.pdf"');
        assert.equal(preview.signature, '%PDF-');
        await click(previewLink);
        let previewTab;
        await waitFor(async () => {
            const { targetInfos } = await chrome.send('Target.getTargets');
            previewTab = targetInfos.find(tab => tab.type === 'page' && tab.url === previewUrl);
            return Boolean(previewTab);
        }, 'review PDF di tab baru');
        await chrome.send('Target.closeTarget', { targetId: previewTab.targetId });
        await assert.rejects(access(purchaseOrder), { code: 'ENOENT' });
        await click('a[aria-label^="Unduh PDF"]');
        await waitFor(() => access(purchaseOrder).then(() => true), 'unduhan Purchase Order');
        assert.equal((await readFile(purchaseOrder)).subarray(0, 5).toString(), '%PDF-');
        await evaluate(`const status = document.querySelector('[data-procurement-status]');
            status.value = 'arrived';
            status.dispatchEvent(new Event('change', { bubbles: true }));`);
        await contains('Status pengadaan diperbarui.');
        assert.equal(dbValue('select status from stock_procurements where id=1'), 'arrived');
        await click(applyButton);
        await contains('Pengadaan berhasil diterapkan ke stok gudang.');
        await contains('Sudah diterapkan');
        assert.equal(warehouse(), initialWarehouse + 5);
        assert.equal(system(), initialSystem);
        assert.equal(longWarehouse(), initialLongWarehouse + 3);
        assert.equal(longSystem(), initialLongSystem);
        await screenshot('daftar-pengadaan');
        await go('/admin/warehouse-reports?tab=procurements', '/admin/warehouse-reports');
        await click('details summary');
        await contains('Rp 70.000,00');
        await contains('Rp 350.000,00');
        await go('/admin/warehouse');
        await screenshot('persediaan-gudang');
        await go('/admin/stock-opname');
        await evaluate('window.confirm = () => true');
        const adjustAll = 'form[action$="/adjust-all"] button';
        assert.equal(await evaluate(`document.querySelector(${JSON.stringify(adjustAll)}).textContent.trim()`), 'Sesuaikan Semua');
        await click(adjustAll);
        await contains('Stok sistem untuk 2 varian produk berhasil disesuaikan.');
        assert.equal(system(), warehouse());
        assert.equal(longSystem(), longWarehouse() - heldLong);
        assert.equal(await evaluate(`document.querySelector(${JSON.stringify(adjustAll)}).disabled`), true);
        await screenshot('stock-opname');
        console.log('Lulus: buat pengadaan, review dan unduh PDF, status, penerapan ke gudang, dan opname massal.');
    }

    async function verifyChatAndReports() {
        await login('customer_chat', '/homePage');
        await go('/products/1');
        await click('#btnAskProduct');
        await pathname('/chat');
        await contains('Lampiran produk · Belum terkirim');
        await contains('Batik Browser Test');
        assert.equal(dbValue('select count(*) from chat_messages'), '0');
        await fill('[data-chat-input]', 'Apakah ukuran M masih tersedia?');
        await click('[data-chat-form] button[type="submit"]');
        await contains('Apakah ukuran M masih tersedia?');
        assert.equal(dbValue('select count(*) from chat_messages'), '1');
        assert.equal(await evaluate('Boolean(document.querySelector("[data-chat-draft]"))'), false);
        await screenshot('chat-produk');

        await login('kasir', '/admin/order-status');
        await go('/admin/live-chat');
        await contains('Apakah ukuran M masih tersedia?');
        await contains('Batik Browser Test');
        await fill('[data-chat-input]', 'Ukuran M masih tersedia.');
        await click('[data-chat-form] button[type="submit"]');
        await contains('Ukuran M masih tersedia.');
        await go('/admin/membership-broadcast');
        await fill('input[name="title"]', 'Promo batik akhir pekan');
        await fill('textarea[name="message"]', 'Cek koleksi batik minggu ini.');
        await click('#broadcast-preview');
        await contains('Pratinjau pesan di Live Chat');
        assert.equal(dbValue('select count(*) from chat_broadcasts'), '0');
        await click('#broadcast-send');
        await contains('Promo tersimpan di live chat');
        assert.equal(dbValue('select count(*) from chat_broadcasts'), '1');

        await login('customer_chat', '/homePage');
        await go('/chat');
        await contains('Ukuran M masih tersedia.');
        await contains('Promo batik akhir pekan');
        await contains('Cek koleksi batik minggu ini.');

        await login('finance', '/admin/payments');
        await go('/admin/sales-report');
        assert.equal(await evaluate(`Array.from(document.querySelectorAll('th'))
            .some(node => node.textContent.trim() === 'Waktu bayar (WIB)')`), true);
        await contains('Rincian Refund');
        const exportUrl = await evaluate(`document.querySelector('a[href*="/sales-report/export"]')?.href ?? null`);
        assert(exportUrl, 'Tautan ekspor CSV tersedia');
        const csv = await evaluate(`fetch(${JSON.stringify(exportUrl)}).then(response => response.text())`);
        assert(csv.includes('Waktu (WIB)') && csv.includes('Refund,'), 'CSV memuat kolom dan baris refund');
        await go('/admin/notifications');
        await contains('Pemeriksaan retur selesai. Pengembalian dana menunggu Finance.');
        assert.equal(await evaluate('document.body.innerText.includes("Pesan pelanggan baru")'), false);
        console.log('Lulus: draft, lampiran chat, balasan admin, broadcast Live Chat, isolasi inbox, dan ekspor penjualan serta refund.');
    }

    if (!procurementOnly) {
        await verifyCheckoutAndRoles();
        await verifyFulfillment();
        await verifyReturns();
        await verifyRefund();
        await verifySamePriceChoice();
        await verifyMembership();
        await verifyMemberPrices();
    }
    await verifyProcurement();
    if (!procurementOnly) {
        await verifyChatAndReports();
        await command('Emulation.setDeviceMetricsOverride', {
            width: 390, height: 844, deviceScaleFactor: 1, mobile: true,
        });
        await command('Network.clearBrowserCookies');
        await go('/homePage');
        await contains('Batik Browser Test');
        await screenshot('katalog-mobile');
    }
    console.log(`Artefak browser: ${artifacts}`);
} catch (error) {
    console.error(error.message);
    console.error(`Folder pengujian: ${artifacts}`);
    process.exitCode = 1;
} finally {
    chrome.close();
    processes.forEach((process) => process.kill());
}

function php(cwd, env, args) {
    return execFileSync('php', args, { cwd, env, stdio: 'inherit' });
}

function launch(cwd, env, origin) {
    const router = path.join(cwd, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
    const server = spawn('php', ['-S', new URL(origin).host, router], {
        cwd: path.join(cwd, 'public'), env, stdio: ['ignore', 'ignore', 'pipe'],
    });
    server.stderr.resume();
    processes.push(server);
}

async function appEnv(name, origin) {
    const storage = path.join(artifacts, name);
    await Promise.all([
        'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private',
    ].map((dir) => mkdir(path.join(storage, dir), { recursive: true })));

    return {
        ...process.env,
        APP_ENV: 'local',
        APP_DEBUG: 'false',
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_URL: origin,
        APP_CONFIG_CACHE: path.join(storage, 'config.php'),
        APP_ROUTES_CACHE: path.join(storage, 'routes.php'),
        LARAVEL_STORAGE_PATH: storage,
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_URL: '',
        SESSION_DRIVER: 'file',
        CACHE_STORE: 'file',
        MAIL_MAILER: 'array',
        QUEUE_CONNECTION: 'sync',
    };
}

async function localOrigin() {
    const server = createServer();
    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    const { port } = server.address();
    await new Promise((resolve, reject) => server.close((error) => error ? reject(error) : resolve()));
    return `http://127.0.0.1:${port}`;
}

async function waitFor(callback, label) {
    const deadline = Date.now() + 20000;
    let lastError;
    while (Date.now() < deadline) {
        try {
            if (await callback()) return;
        } catch (error) {
            lastError = error;
        }
        await delay(150);
    }
    throw new Error('Waktu tunggu habis untuk '+label+'.', { cause: lastError });
}
