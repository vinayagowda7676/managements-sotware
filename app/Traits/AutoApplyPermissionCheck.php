<?php

namespace App\Traits;

use Illuminate\Support\Facades\Schema;

trait AutoApplyPermissionCheck
{
    /**
     * Apply permission check to a model query
     *
     * @param string $modelClass The fully qualified model class name
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function queryWithPermission($modelClass)
    {
        return $modelClass::withPermissionCheck();
    }

    /**
     * Apply permission scope to the query based on user's permissions
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $module The module name (e.g., 'roles', 'permissions')
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applyPermissionScope($query, $module)
    {
        // Skip permission check if no authenticated user (e.g., in console commands)
        if (!auth()->check()) {
            return $query;
        }

        $user = auth()->user();
        
        // Check if user is superadmin - they can see everything
        if ($user->hasRole(['superadmin'])) {
            return $query;
        }
        
        // For company users, show their created records plus system records with no creator
        if ($user->hasRole(['company'])) {
            if (Schema::hasColumn($query->getModel()->getTable(), 'created_by')) {
                return $query->where(function ($q) use ($user) {
                    $q->where('created_by', $user->id)->orWhereNull('created_by');
                });
            }
        }
        
        // checkPermissionTo returns false (instead of throwing) when the permission doesn't exist

        // If user has permission to list all items, return the query without filtering
        if ($user->checkPermissionTo("manage-any-{$module}")) {
            return $query;
        }

        // Module access defaults to showing only own records
        if ($user->checkPermissionTo("access-{$module}-module")) {
            if (Schema::hasColumn($query->getModel()->getTable(), 'created_by')) {
                return $query->where('created_by', $user->id);
            }
            return $query;
        }

        // If user has permission to list only their own items, filter by created_by
        if ($user->checkPermissionTo("manage-own-{$module}")) {
            if (Schema::hasColumn($query->getModel()->getTable(), 'created_by')) {
                return $query->where('created_by', $user->id);
            }
            return $query;
        }

        // View permission defaults to showing only own records
        if ($user->checkPermissionTo("view-{$module}")) {
            if (Schema::hasColumn($query->getModel()->getTable(), 'created_by')) {
                return $query->where('created_by', $user->id);
            }
            return $query;
        }
        
        // If user doesn't have any relevant permissions, return no results
        return $query;
    }
}