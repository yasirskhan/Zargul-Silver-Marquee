<?php
declare(strict_types=1);

namespace Hafzatech\Central;

/** Escaped private staff customer-name picker, no protected account fields. */
final class CentralStaffCustomerDirectoryRenderer
{
    /** @param array<int,array{id:string,legal_name:string}> $rows */
    public static function html(array $rows,string $csrf,string $prefix=''):string
    {
        if(count($rows)>20 || strlen($prefix)>64 ||
            preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) {
            throw new RegistrationError('invalid_customer_directory_response');
        }
        $e=static fn(string $v):string=>
            htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $proof='<input type="hidden" name="staff_csrf" value="'.$e($csrf).'">';
        $listing='';
        foreach($rows as $row) {
            if(!is_string($row['id']??null) ||
               preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                   $row['id'])!==1 ||
               !is_string($row['legal_name']??null) ||
               strlen($row['legal_name'])>500) {
                throw new RegistrationError('invalid_customer_directory_response');
            }
            $listing.='<tr><td><strong>'.$e($row['legal_name']).'</strong></td><td><code>'.$e($row['id']).'</code></td><td class="central-directory-actions">'.
                ' <a href="/staff/customers/'.$e($row['id']).'">Open workspace</a>'.
                '<form method="post" action="/staff/dashboard">'.$proof.
                '<input type="hidden" name="customer_id" value="'.$e($row['id']).'">'.
                '<button type="submit">Open protected workspace</button></form></td></tr>';
        }
        if($listing==='')$listing='<tr><td colspan="3">No accessible customers match the search.</td></tr>';
        return '<section aria-label="Private HAFZATECH customer directory">'.
            '<h1>Find authorized customers</h1>'.
            '<p>Only customers within your current staff permissions appear. '.
            'Opening an account requires another authorization check.</p>'.
            '<form class="central-directory-search" method="post" action="/staff/customers/directory">'.$proof.
            '<label>Business name prefix <input name="search" maxlength="64" '.
            'value="'.$e($prefix).'"></label>'.
            '<button type="submit">Find customers</button></form>'.
            '<p class="central-directory-count">Showing '.count($rows).' authorized customer'.(count($rows)===1?'':'s').'.</p>'.
            '<div class="central-directory-table"><table>'.
            '<caption>Authorized customer workspaces</caption>'.
            '<thead><tr><th scope="col">Business name</th><th scope="col">Customer ID</th><th scope="col">Actions</th></tr></thead>'.
            '<tbody>'.$listing.'</tbody></table></div>'.
            '<p><a href="/staff/home">Back to staff home</a></p>'.
            '</section>';
    }
}
