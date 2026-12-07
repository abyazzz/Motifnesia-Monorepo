<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:16px;margin-bottom:16px;">
    <div>
        <label for="addressLabel" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Label Alamat</label>
        <input type="text" id="addressLabel" name="label" style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;" placeholder="Rumah / Kantor">
    </div>
    <div>
        <label for="recipientName" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Nama Penerima <span style="color:#ef4444;">*</span></label>
        <input type="text" id="recipientName" name="recipient_name" required style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;" placeholder="Nama penerima">
    </div>
</div>

<div style="margin-bottom:16px;">
    <label for="addressPhone" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Nomor HP <span style="color:#ef4444;">*</span></label>
    <input type="text" id="addressPhone" name="phone_number" required style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;" placeholder="08xxxxxxxxxx">
</div>

<div style="margin-bottom:16px;">
    <label for="addressLineInput" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Alamat Lengkap <span style="color:#ef4444;">*</span></label>
    <textarea id="addressLineInput" name="address_line" required rows="3" style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;resize:vertical;" placeholder="Jalan, No. Rumah, RT/RW"></textarea>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:16px;margin-bottom:16px;">
    <div>
        <label for="addressCity" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Kota <span style="color:#ef4444;">*</span></label>
        <input type="text" id="addressCity" name="city" required style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;">
    </div>
    <div>
        <label for="addressProvince" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Provinsi <span style="color:#ef4444;">*</span></label>
        <input type="text" id="addressProvince" name="province" required style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;">
    </div>
    <div>
        <label for="addressPostal" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Kode Pos <span style="color:#ef4444;">*</span></label>
        <input type="text" id="addressPostal" name="postal_code" required style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;">
    </div>
</div>

<div style="margin-bottom:24px;">
    <label for="addressNotes" style="display:block;color:rgba(255,255,255,.7);font-size:.875rem;font-weight:600;margin-bottom:8px;">Catatan (Opsional)</label>
    <textarea id="addressNotes" name="notes" rows="2" style="width:100%;padding:12px 16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:12px;color:#fff;font-size:.875rem;outline:none;resize:vertical;" placeholder="Patokan, instruksi khusus, dll"></textarea>
</div>
