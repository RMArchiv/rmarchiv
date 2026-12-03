<x-common.field name="name" :label="__('permissions_ui.name')" :help="__('permissions_ui.name_help')" required maxlength="255" pattern="[a-zA-Z0-9_\-]+" />
<x-common.field name="dname" :label="__('permissions_ui.display_name')" required maxlength="255" />
<x-common.field name="desc" :label="__('app.description')" maxlength="255" />
