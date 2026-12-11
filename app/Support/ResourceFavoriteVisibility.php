<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Current public resource metadata has no per-resource ACL. This narrower
 * candidate policy only admits addressable catalog identities; it never
 * authorizes delivery, previews, licensing or access to resource bytes.
 */
final class ResourceFavoriteVisibility
{
    public static function linkable(?object $resource): bool
    {
        return $resource!==null
            && in_array($resource->type,['gfx','sfx','scripts','tools'],true)
            && is_string($resource->cat)
            && preg_match('/\A[a-zA-Z0-9_-]+\z/D',$resource->cat)===1;
    }

    /** Early privacy boundary, deliberately independent of session and DB. */
    public static function privateResponse(Request $request): bool
    {
        return $request->is('library/resource-favorites','library/resource-favorites/*','library/resource-collections','library/resource-collections/*')
            || ((config('resource_library.enabled')===true || config('resource_library.collections_enabled')===true)
                && $request->isMethodSafe() && $request->is('resources','resources/*'));
    }
}
