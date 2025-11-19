/*
File: script.js
Fungsi: Menangani kalkulasi harga real-time di halaman detail_produk.php
*/

document.addEventListener("DOMContentLoaded", function() {
    const orderForm = document.getElementById("orderForm");
    if (!orderForm) return;

    const inputPanjang = document.getElementById("panjang");
    const inputLebar = document.getElementById("lebar");
    // tinggi dihapus
    const inputJumlah = document.getElementById("jumlah");
    const rowJumlah = document.getElementById("row_jumlah");
    const materialSelect = document.getElementById("material");
    var _elNama = document.getElementById("nama_jasa");
    const namaJasa = (_elNama && _elNama.value ? _elNama.value : '').toLowerCase();
    const displayHarga = document.getElementById("estimasi_harga");
    const displayKalkulasi = document.getElementById("kalkulasi_info");
    const displayPreviewInfo = document.getElementById("previewInfo");
    const hargaDasarText = document.getElementById("harga_dasar_text");
    const hargaPerUnitInfo = document.getElementById("harga_per_unit_info");

    const formDataPerUnit = orderForm.dataset.perUnit === '1';
    const formPricingType = orderForm.dataset.pricingType || '';
    const BASE_HARGA_METER = parseNum(orderForm.dataset.hargaMeter || 0);
    const BASE_HARGA_UNIT = parseNum(orderForm.dataset.hargaUnit || 0);

    const PRICE_M2 = {};
    const PER_UNIT_PRICE = BASE_HARGA_UNIT || 35000;

    function isPerUnit() {
        if (formPricingType === 'per_unit') return true;
        if (formPricingType === 'per_m2') return false;
        return formDataPerUnit;
    }

    function getMaterialPrice() {
        const mat = materialSelect ? materialSelect.value : '';
        const opt = materialSelect && materialSelect.selectedOptions ? materialSelect.selectedOptions[0] : null;
        const dataPrice = opt && opt.dataset && opt.dataset.price ? parseNum(opt.dataset.price) : 0;
        if (dataPrice > 0) return dataPrice;
        if (BASE_HARGA_METER > 0) return BASE_HARGA_METER;
        return PRICE_M2[mat] || 0;
    }

    function formatRupiah(angka) {
        const n = Math.round((+angka) || 0);
        return n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    function parseNum(v) {
        const s = String(v ?? '').replace(',', '.');
        const f = parseFloat(s);
        return isNaN(f) ? 0 : f;
    }

    function updateHargaDasar() {
        if (isPerUnit()) {
            if (hargaDasarText) hargaDasarText.innerHTML = `Rp ${formatRupiah(PER_UNIT_PRICE)} <span>/unit</span>`;
            if (hargaPerUnitInfo) hargaPerUnitInfo.style.display = '';
        } else {
            const base = getMaterialPrice();
            if (hargaDasarText) hargaDasarText.innerHTML = `Rp ${formatRupiah(base)} <span>/m2</span>`;
            if (hargaPerUnitInfo) hargaPerUnitInfo.style.display = 'none';
        }
    }

    function toggleMode() {
        if (isPerUnit()) {
            // per unit mode
            if (rowJumlah) rowJumlah.style.display = '';
            if (inputJumlah) inputJumlah.required = true;
            if (inputPanjang) inputPanjang.required = false;
            if (inputLebar) inputLebar.required = false;
        } else {
            // m2 mode
            if (rowJumlah) rowJumlah.style.display = 'none';
            if (inputJumlah) inputJumlah.required = false;
            if (inputPanjang) inputPanjang.required = true;
            if (inputLebar) inputLebar.required = true;
        }
        updateHargaDasar();
        calculatePrice();
    }

    function calculatePrice() {
        let totalHarga = 0;
        let kalkulasiText = '';
        let previewText = '';

        if (isPerUnit()) {
            const qty = parseInt((inputJumlah && inputJumlah.value) || '0', 10) || 0;
            totalHarga = qty * PER_UNIT_PRICE;
            kalkulasiText = `Kalkulasi: ${qty} unit x Rp ${formatRupiah(PER_UNIT_PRICE)} = Rp ${formatRupiah(totalHarga)}`;
            previewText = `Jumlah: ${qty} unit`;
        } else {
            const panjang = parseNum(inputPanjang ? inputPanjang.value : 0);
            const lebar = parseNum(inputLebar ? inputLebar.value : 0);
            const base = getMaterialPrice();
            if (panjang > 0 && lebar > 0) {
                const luas = panjang * lebar;
                totalHarga = luas * base;
                kalkulasiText = `Kalkulasi: ${panjang}m x ${lebar}m x Rp ${formatRupiah(base)} /m2 = Rp ${formatRupiah(totalHarga)}`;
                previewText = `Ukuran: ${panjang}m x ${lebar}m`;
            } else {
                totalHarga = 0;
                kalkulasiText = 'Masukkan Panjang dan Lebar untuk menghitung.';
                previewText = 'Ukuran: -';
            }
        }

        displayHarga.textContent = `Rp ${formatRupiah(totalHarga)}`;
        displayKalkulasi.textContent = kalkulasiText;
        displayPreviewInfo.textContent = previewText;
    }

    // events
    if (materialSelect) materialSelect.addEventListener('change', () => { updateHargaDasar(); calculatePrice(); });
    if (inputPanjang) {
        inputPanjang.addEventListener('input', calculatePrice);
        inputPanjang.addEventListener('keyup', calculatePrice);
        inputPanjang.addEventListener('change', calculatePrice);
    }
    if (inputLebar) {
        inputLebar.addEventListener('input', calculatePrice);
        inputLebar.addEventListener('keyup', calculatePrice);
        inputLebar.addEventListener('change', calculatePrice);
    }
    if (inputJumlah) {
        inputJumlah.addEventListener('input', calculatePrice);
        inputJumlah.addEventListener('keyup', calculatePrice);
        inputJumlah.addEventListener('change', calculatePrice);
    }
    if (orderForm) {
        orderForm.addEventListener('submit', () => {
            // Pastikan hanya field relevan yang ikut dikirim
            if (isPerUnit()) {
                if (inputPanjang) inputPanjang.value = '';
                if (inputLebar) inputLebar.value = '';
            } else {
                if (inputJumlah) inputJumlah.value = '';
            }
        });
    }

    // init
    toggleMode();
});



