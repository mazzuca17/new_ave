<input type="hidden" name="context_token" value="{{ session(\App\Services\InstitutionContextService::SESSION_TOKEN) }}">
<input type="hidden" name="context_school_id" value="{{ session(\App\Services\InstitutionContextService::SESSION_SCHOOL) }}">
<input type="hidden" name="context_role_id" value="{{ session(\App\Services\InstitutionContextService::SESSION_ROLE) }}">
