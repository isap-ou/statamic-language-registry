<?php

namespace Isapp\LanguageRegistry\Tests\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\Role;
use Statamic\Facades\User;

/**
 * Users who are not super users, for the tests of rights.
 */
trait MakesEditors
{
    /**
     * A saved user with a new role that has these permissions. The role file goes to
     * the temporary folder and is deleted after the test.
     *
     * @param  list<string>  $permissions
     */
    protected function editor(array $permissions): UserContract
    {
        $roles = (string) tempnam(sys_get_temp_dir(), 'roles');
        $this->beforeApplicationDestroyed(fn () => File::delete($roles));
        Role::path($roles);
        $role = 'editor_'.Str::lower(Str::random(8));
        Role::make($role)->permissions(['access cp', ...$permissions])->save();

        return User::make()->email(Str::random(8).'@example.com')->assignRole($role)->save();
    }
}
