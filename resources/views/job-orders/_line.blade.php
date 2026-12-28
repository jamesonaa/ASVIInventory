<div class="row g-2 align-items-start jo-line" data-line="{{ $i }}">
    <div class="col-12 col-md-3"><input type="text" name="lines[{{ $i }}][section]" value="{{ $row['section'] ?? '' }}" list="sectionOptions" maxlength="80" class="form-control form-control-sm jo-section" placeholder="Section" aria-label="Section" autocomplete="off"></div>
    <div class="col-12 col-md">
        <input type="text" name="lines[{{ $i }}][item]" value="{{ $row['item'] ?? '' }}" list="itemOptions" maxlength="255" class="form-control form-control-sm jo-item @error("lines.$i.item") is-invalid @enderror" placeholder="Item" aria-label="Item" autocomplete="off">
    </div>
    <div class="col-5 col-md-1"><input type="number" name="lines[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}" min="0" step="any" inputmode="decimal" class="form-control form-control-sm text-end jo-qty @error("lines.$i.qty") is-invalid @enderror" placeholder="Qty" aria-label="Quantity"></div>
    <div class="col-5 col-md-1"><input type="text" name="lines[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" list="unitOptions" maxlength="20" class="form-control form-control-sm jo-unit @error("lines.$i.unit") is-invalid @enderror" placeholder="Unit" aria-label="Unit" autocomplete="off"></div>
    <div class="col-2 col-md-auto text-end"><button type="button" class="btn btn-sm btn-outline-danger jo-remove" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></div>
</div>
