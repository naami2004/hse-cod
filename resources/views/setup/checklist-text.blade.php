{{ __('setup.checklist_title') }}
{{ str_repeat('=', 60) }}

[ ] {{ __('setup.checklist_dns') }}
[ ] {{ __('setup.checklist_service') }}
[ ] {{ __('setup.checklist_spn') }}
[ ] {{ __('setup.checklist_groups') }}
[ ] {{ __('setup.checklist_ca') }}
[ ] {{ __('setup.checklist_firewall') }}
[ ] {{ __('setup.checklist_gpo') }}
[ ] {{ __('setup.checklist_smtp') }}
[ ] {{ __('setup.checklist_time') }}
@if (!empty($appFqdn ?? null))
App FQDN: {{ $appFqdn }}
@endif
@if (!empty($realm ?? null))
Realm: {{ $realm }}
@endif
@if (!empty($netbios ?? null))
NetBIOS: {{ $netbios }}
@endif

{{ __('setup.locked_note') }}
