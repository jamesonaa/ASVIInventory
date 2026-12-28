<div class="row g-2 align-items-start jo-line" data-line="{{ $i }}">
    <input type="hidden" name="lines[{{ $i }}][section]" value="{{ $section ?? '' }}" class="jo-section">
    <div class="col-12 col-md">
        <input type="text" name="lines[{{ $i }}][item]" value="{{ $row['item'] ?? '' }}" list="itemOptions" maxlength="255" class="form-control form-control-sm jo-item @error("lines.$i.item") is-invalid @enderror" placeholder="Choose from the General Pricelist" aria-label="Item" autocomplete="off">
    </div>
    <div class="col-5 col-md-2"><input type="number" name="lines[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}" min="0" step="any" inputmode="decimal" class="form-control form-control-sm text-end jo-qty @error("lines.$i.qty") is-invalid @enderror" placeholder="Qty" aria-label="Quantity"></div>
    <div class="col-5 col-md-2"><input type="text" name="lines[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" list="unitOptions" maxlength="20" class="form-control form-control-sm jo-unit @error("lines.$i.unit") is-invalid @enderror" placeholder="Unit" aria-label="Unit" autocomplete="off"></div>
    <div class="col-2 col-md-auto text-end"><button type="button" class="btn btn-sm btn-outline-danger jo-remove" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></div>
</div>
