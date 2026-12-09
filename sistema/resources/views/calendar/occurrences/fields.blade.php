@csrf
<input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
<input type="hidden" name="revision" value="{{ is_numeric(old('revision')) ? old('revision') : ($date->revision_id ?? 0) }}">
