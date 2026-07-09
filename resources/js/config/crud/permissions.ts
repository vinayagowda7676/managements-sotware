// config/crud/permissions.ts
import { CrudConfig } from '@/types/crud';
import { columnRenderers } from '@/utils/columnRenderers';
import { t } from '@/utils/i18n';

export const permissionsConfig: CrudConfig = {
  entity: {
    name: 'permissions',
    endpoint: route('permissions.index'),
    permissions: {
      view: 'permission_view_any',
      create: 'permission_manage',
      edit: 'permission_manage',
      delete: 'permission_manage'
    }
  },
  description: t('Manage system permissions for different modules'),
  table: {
    columns: [
      { 
        key: 'module', 
        label: t('Module'), 
        sortable: true,
        render: columnRenderers.status({
          [t('Products')]: 'bg-blue-100 text-blue-800',
          [t('Categories')]: 'bg-green-100 text-green-800',
          [t('Contacts')]: 'bg-purple-100 text-purple-800',
          [t('Permissions')]: 'bg-amber-100 text-amber-800',
          [t('Roles')]: 'bg-red-100 text-red-800',
          [t('Users')]: 'bg-indigo-100 text-indigo-800'
        })
      },
      { key: 'name', label: t('Name'), sortable: true },
      { key: 'label', label: t('Label'), sortable: true },
      { key: 'description', label: t('Description') },
      { 
        key: 'created_at', 
        label: t('Created At'), 
        sortable: true, 
        render: columnRenderers.date() 
      }
    ],
    actions: [
      { 
        label: t('View'), 
        icon: 'Eye', 
        action: 'view', 
        className: 'text-blue-500',
        requiredPermission: 'permission_view_any'
      },
      { 
        label: t('Edit'), 
        icon: 'Edit', 
        action: 'edit', 
        className: 'text-amber-500',
        requiredPermission: 'permission_manage'
      },
      { 
        label: t('Delete'), 
        icon: 'Trash2', 
        action: 'delete', 
        className: 'text-red-500',
        requiredPermission: 'permission_manage'
      }
    ]
  },
  filters: [
    {
      key: 'module',
      label: t('Module'),
      type: 'select',
      options: []
    }
  ],
  form: {
    fields: [
      { name: 'module', label: t('Module'), type: 'text', required: true },
      { 
        name: 'label', 
        label: t('Label'), 
        type: 'text', 
        required: true, 
        description: t('The name field will be automatically generated from this label') 
      },
      { name: 'description', label: t('Description'), type: 'textarea' }
    ]
  }
};