@php($paymentUpload = $paymentUpload ?? false)
<div class="treasury-upload" data-treasury-upload>
    @if(!$paymentUpload)
        <x-ui.input name="photo" :id="$photoId ?? 'photo'" label="Tirar foto da notinha" type="file" capture="environment"
            accept="image/jpeg,image/png,image/webp" :error="$errors->first('photo')" />
    @endif
    <x-ui.input :name="$paymentUpload ? 'payment_files[]' : 'files[]'" :id="$uploadId ?? ($paymentUpload ? 'payment_files' : 'files')"
        :label="$paymentUpload ? 'Selecionar comprovante de pagamento' : 'Selecionar arquivos da notinha'" type="file" multiple
        :accept="$paymentUpload ? '.jpg,.jpeg,.png,.webp,.pdf' : '.jpg,.jpeg,.png,.webp,.pdf,.xml'"
        :hint="$paymentUpload ? 'Imagens ou PDF. Até 10 MB por envio.' : 'Imagens, PDF ou XML da nota. Até 10 MB por envio.'"
        :error="$errors->first($paymentUpload ? 'payment_files.*' : 'files.*') ?: $errors->first($paymentUpload ? 'payment_files' : 'files') ?: $errors->first('files')"
        data-treasury-files />
    <div class="treasury-drop" data-treasury-drop hidden>Arraste arquivos para cá ou use o seletor acima.</div>
    <ul class="treasury-previews" data-treasury-previews aria-label="Arquivos selecionados" aria-live="polite" hidden></ul>
</div>
