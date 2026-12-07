<?php

namespace TSJIPPY\USERMANAGEMENT;

use TSJIPPY;

// edit users dropdown
add_action('tsjippy-user-pages-description', __NAMESPACE__ . '\userDescription');

/**
 * Add a user edit button
 * 
 * @param   \WP_User    $user
 */
function userDescription($user)
{
    $family    = new TSJIPPY\FAMILY\Family();

    //Add a useraccount edit button if the user has the usermanagement role
    if (in_array('usermanagement', wp_get_current_user()->roles)) {
        $url    = get_permalink(SETTINGS['user-edit-page'] ?? '');
        if (!$url) {
            return;
        }

        $url .= '/?user-id=';

        ?>
        <div class='flex edit-useraccounts'>
            <a href='<?php echo esc_url($url.$user->ID);?>' class='button'>
                Edit useraccount for <?php echo esc_html($user->first_name);?>
            </a>
            <?php
            $partner    = $family->getPartner($user->ID, true);
            if ($partner) {
                ?>
                <a  href='<?php echo esc_url($url.$partner->ID);?>' class='button'>
                    Edit useraccount for <?php echo esc_html($partner->first_name);?>
                </a>
                <?php
            }

            $children    = $family->getChildren($user);
            if ($children) {
                foreach ($children as $child) {
                    ?>
                    <a href='<?php echo esc_url($url.$child);?>' class='button'>
                        Edit useraccount for <?php echo esc_html(get_userdata($child)->first_name);?>
                    </a>
                    <?php
                }
            }
            ?>
        </div>
        <?php
    }
}

/**
 * Renders the post select drop down
 * 
 * @param   string  $tabName
 * @param   string  $class
 */
function printFormSelector($tabName, $class=''){
    $forms    = new TSJIPPY\FORMS\Forms();
    $forms->getForms();

    if (empty($forms->forms)) {
        return false;
    }

    ?>
    <form method="post" class="<?php echo esc_attr($class);?>">
        <input type='hidden' name='tabname' value='<?php echo esc_attr($tabName);?>'>

        <select name='postid'>
            <?php
            foreach($forms->forms as $form){
                ?>
                <option value='<?php echo esc_attr($form['formData']->postId);?>'><?php echo esc_attr($form['formData']->name);?></option>
                <?php
            }
            ?>
        </select>
        <br>
        <input type='submit' class="button small">
        <br>
        <br>
    </form>
    <?php
}

/**
 * Shows a slector when there is no form found for a specific section
 * 
 * @param   string  $tabName
 */
function handleEmptyPostId($tabName){
    /**
     * Filters the list off userpage tabnames we do not try to find a form for
     * 
     * @param   array   $tabnames
     */
    $tabsWithoutForms   = apply_filters('tsjippy-user-management-tabs-wthout-filters', ['dashboard', 'login-info', 'roles']);
    
    if(
        empty($tabName) || 
        str_contains($tabName, 'child-') || 
        in_array($tabName, $tabsWithoutForms)
    ){
        return 0;
    }

    /**
     * Store choosen post id
     */
    if(!empty($_POST['postid']) && ($_POST['tabname'] ?? '') == $tabName){
        $postId     = (int) $_POST['postid'];
        $settings   = SETTINGS;

        $settings[$tabName]    = $postId;

        update_option('tsjippy_user-management_settings', $settings);

        return $postId;
    }

    /**
     * Check if needed
     */
    if(!empty(SETTINGS[$tabName])){
        return SETTINGS[$tabName];
    }

    ob_start();

    ?>
    <div class='warning'>
        No form found for <?php echo esc_attr($tabName);?><br>
        Please select one.
        <?php printFormSelector($tabName);?>
    </div>
    <?php

    return ob_get_clean();
    
}

/**
 * Adds buttons to change the form or to edit the current form
 * if the current user has enough permissions
 * 
 * @param   int     $postId
 * @param   string  $tabName
 * @param   boolean $echo
 */
function addFormControls($postId, $tabName, $echo=false){
    if(!current_user_can('edit_others_posts')){
        return '';
    }

    if(!$echo){
        ob_start();
    }

    ?>
    <button type='button' class='tsjippy button small' onclick="this.parentElement.querySelector('.change-form-wrapper').classList.toggle('hidden')">Change Form</button>
    <?php
    printFormSelector($tabName, 'hidden change-form-wrapper');

    edit_post_link('Edit Form', '', '', $postId, 'tsjippy button');

    if(!$echo){
        return ob_get_clean();
    }
}

//Shortcode for userdata forms
add_shortcode("tsjippy_user-info", __NAMESPACE__ . '\userInfoPage');
/**
 * @param   array   $atts
 */
function userInfoPage($atts)
{
    if (!is_user_logged_in()) {
        if (function_exists('TSJIPPY\LOGIN\loginModal')) {
            TSJIPPY\LOGIN\loginModal("You do not have permission to see this, sorry. ");
            return '';
        }

        return "<p>You do not have permission to see this, sorry.</p>";
    }

    wp_enqueue_style('tsjippy_forms_style');
    wp_enqueue_style('tsjippy_useraccount');

    wp_enqueue_script_module('@tsjippy/userpage');

    $a = shortcode_atts(array(
        'currentuser' => false,
        'id'          => '',
    ), $atts);

    $showCurrentUserData = $a['currentuser'];

    //Variables
    $family             = new TSJIPPY\FAMILY\Family();
    $genericInfoRoles   = array_merge(['usermanagement'], ['administrator']);
    $user               = wp_get_current_user();
    $userRoles          = array_combine($user->roles, $user->roles);
    $tabs               = [];
    $html               = '';
    $userAge            = 19;
    $availableForms     = SETTINGS['enabled-forms'] ?? [];
    $userSelectRoles    = apply_filters('tsjippy-user-management-page-dropdown', $genericInfoRoles);

    $tab                = str_replace('-info', '', TSJIPPY\sanitize($_GET['main-tab'] ?? '')); 

    $postId             = SETTINGS[$tab] ?? SETTINGS[str_replace('-', '_', $tab)] ?? SETTINGS['user_' . $tab] ?? 0;

    if(empty($postId)){
        $html    = handleEmptyPostId($tab);

        if(is_numeric($html)){
            $postId = $html;
            $html   = '';
        }
    }

    //Showing data for current user
    if ($showCurrentUserData) {
        $userId = get_current_user_id();
        //Display a select to choose which users data should be shown
    } elseif (array_intersect($userSelectRoles, $userRoles)) {
        $userId    = $a['id'];
        $user      = false;

        if (isset($_GET["user-id"])) {
            $userId    = (int) $_GET['user-id'];
        }

        if (is_numeric($userId)) {
            $user    = get_userdata($userId);
        }

        if (!$user) {
            return TSJIPPY\userSelect("Select an user to show the data of:", false, false, '', 'user-selection', [], '', []);
        }

        $userBirthday = get_user_meta($userId, "tsjippy_birthday", true);
        if (!empty($userBirthday)) {
            $userAge = date_diff(date_create(gmdate("Y-m-d")), date_create($userBirthday))->y;
        }
    } else {
        return "<div class='error'>You do not have permission to see this, sorry.</div>";
    }

    //Continue only if there is a selected user
    if (!is_numeric($userId)) {
        return "<div class='error'>No user to display</div>";
    }

    /*
        Dashboard
    */
    if (isset($userRoles['usermanagement']) || $showCurrentUserData) {
        if ($showCurrentUserData) {
            $admin         = false;
        } else {
            $admin         = true;
        }

        //Add a tab button
        $tabs[]    = "<li class='tablink active' id='show-dashboard' data-target='dashboard'>Dashboard</li>";
        $html .= "<div id='dashboard'>";
        if (!isset($_GET['main-tab']) || $_GET['main-tab'] == 'dashboard') {
            $html    .= showDashboard($userId, $admin);
        } else {
            $html    .= "<div class='loader-wrapper loading hidden'></div>";
        }
        $html    .= '</div>';
    }

    /*
        GENERIC Info
    */
    if ((array_intersect($genericInfoRoles, $userRoles) || $showCurrentUserData) && isset($availableForms['generic'])) {
        //Add a tab button
        $tabs[]    = '<li class="tablink" id="show-generic-info" data-target="generics-info">Generic info</li>';

        $html    .= "<div id='generics-info' class='tabcontent hidden'>";

        if (($_GET['main-tab'] ?? '') == 'generics-info') {
            $html    .= getGenericsTab($userId);
        } else {
            $html    .= "<div class='loader-wrapper loading hidden'></div>";
        }

        $html    .= "</div>";
    }

    /*
        Family Info
    */
    if (
        (
            array_intersect($genericInfoRoles, $userRoles) ||        // we do  have permission to view others data
            $showCurrentUserData                                    // or its our own data
        ) &&
        isset($availableForms['family'])                            // and the family form is enabled
    ) {
        $shouldShow    = apply_filters('tsjippy-user-management-should-show-family-form', true, $userId);

        if ($shouldShow && $userAge > 18) {
            //Tab button
            $tabs[]    = '<li class="tablink" id="show-family-info" data-target="family-info">Family</li>';

            //Content
            $html    .= '<div id="family-info" class="tabcontent hidden">';

            if (($_GET['main-tab'] ?? '') == 'family-info') {
                $html    .= addFormControls($postId, 'family');

                $forms  = new TSJIPPY\FORMS\Forms(postId: $postId);
                $html    .= $forms->showForm(false);
            } else {
                $html    .= "<div class='loader-wrapper loading hidden'></div>";
            }

            $html .= '</div>';
        }
    }

    /*
        Location Info
    */
    if (
        (
            array_intersect($genericInfoRoles, $userRoles) ||
            $showCurrentUserData
        ) &&
        isset($availableForms['location'])
    ) {
        $shouldShow    = apply_filters('tsjippy-user-management-should-show-location-form', true, $userId);

        if ($shouldShow) {
            //Add tab button
            $tabs[]    = '<li class="tablink" id="show-location-info" data-target="location-info">Location</li>';

            //Content
            $html .= '<div id="location-info" class="tabcontent hidden">';

            if (($_GET['main-tab'] ?? '') == 'location-info') {
                $html    .= addFormControls($postId, 'location');

                $forms  = new TSJIPPY\FORMS\Forms(postId: $postId);
                $html    .= $forms->showForm(false);
            } else {
                $html    .= "<div class='loader-wrapper loading hidden'></div>";
            }

            $html .= '</div>';
        }
    }

    /*
        LOGIN Info
    */
    if (isset($userRoles['usermanagement'])) {
        //Add a tab button
        $tabs[]    = '<li class="tablink" id="show-login-info" data-target="login-info">Login info</li>';

        $html .= changePasswordForm($userId);
    }

    /*
        PROFILE PICTURE Info
    */
    if ((isset($userRoles['usermanagement']) || $showCurrentUserData) && isset($availableForms['profile picture'])) {
        $shouldShow    = apply_filters('tsjippy-user-management-should-show-picture-form', true, $userId);

        if ($shouldShow) {
            //Add tab button
            $tabs[]    = '<li class="tablink" id="show-profile-picture-info" data-target="profile-picture-info">Profile picture</li>';

            //Content
            $html    .= '<div id="profile-picture-info" class="tabcontent hidden">';

            if (($_GET['main-tab'] ?? '') == 'profile-picture-info') {
                $html    .= addFormControls($postId, 'profile_picture');

                if ($family->isChild($userId)) {
                    $forms  = new TSJIPPY\FORMS\Forms(postId: $postId);
                    $html    .= $forms->showForm(false);
                } else {
                    $forms  = new TSJIPPY\FORMS\Forms(postId: $postId);
                    $html    .= $forms->showForm(false);
                }
            } else {
                $html    .= "<div class='loader-wrapper loading hidden'></div>";
            }

            $html .= '</div>';
        }
    }

    /*
        Roles
    */
    if (isset($userRoles['rolemanagement']) || isset($userRoles['administrator'])) {
        //Add a tab button
        $tabs[]    = '<li class="tablink" id="show-roles" data-target="role-info">Roles</li>';

        //Content
        ob_start();
        ?>
        <div id="role-info" class="tabcontent hidden">
            <h3>
                Select user roles
            </h3>
            <p>
                Select the roles this user should have.<br>
                If you want to disable a user go to the login info tab.
            </p>
            <form>
                <input type='hidden' class='no-reset' name='user-id' value='<?php echo esc_attr($userId); ?>'>
                <?php
                displayRoles($userId);

                TSJIPPY\addSaveButton('updateroles', 'Update roles');
                ?>
            </form>
        </div>

        <?php
        $html    .= ob_get_clean();
    }

    /*
        SECURITY INFO
    */
    if (
        (
            array_intersect($genericInfoRoles, $userRoles) ||
            $showCurrentUserData
        ) &&
        isset($availableForms['security'])
    ) {
        $shouldShow    = apply_filters('tsjippy-user-management-should-show-security-form', true, $userId);

        if ($shouldShow) {
            //Tab button
            $tabs[]    = "<li class='tablink' id='show-security-info' data-target='security-info'>Security</li>";

            //Content
            $html    .= "<div id='security-info' class='tabcontent hidden'>";

            if (($_GET['main-tab'] ?? '') == "security-info") {
                $html    .= addFormControls($postId, 'security');

                $forms  = new TSJIPPY\FORMS\Forms(postId: $postId);
                $html    .= $forms->showForm(false);
            } else {
                $html    .= "<div class='loader-wrapper loading hidden'></div>";
            }

            $html .= '</div>';
        }
    }

    //  Add filter to add extra pages, children tabs should always be last
    /**
     * Filters the tab content of the profile page
     * @param   array       $content                contains index 'tabs' for the tab buttons html and 'html' for the content of each tab
     * @param   bool        $showCurrentUserData    Current or another user
     * @param   \WP_User    $user                   The user data
     * @param   int         $userAge                THe age of the user
     */
    $filteredHtml = apply_filters('tsjippy-user-management-user-info-page', ['tabs' => $tabs, 'html' => $html], $showCurrentUserData, $user, $userAge);
    $tabs         = $filteredHtml['tabs'];
    $html         = $filteredHtml['html'];

    /*
        CHILDREN TABS
    */
    if ($showCurrentUserData) {
        foreach ($family->getChildren($user) as $childId) {
            $firstName = get_userdata($childId)->first_name;

            //Add tab button
            $tabs[]    = "<li class='tablink' id='show-child-info-$childId' data-target='child-info-$childId'>$firstName</li>";

            //Content
            $html    .= "<div id='child-info-$childId' class='tabcontent hidden'>";

            $html    .= "<div class='loader-wrapper loading hidden'></div>";

            $html .= '</div>';
        }
    }

    $result    = "<div style='min-width: 50vw;'>";
    $result    .= "<nav id='profile-menu'>";
    $result    .= "<ul id='profile-menu-list'>";
    foreach ($tabs as $tab) {
        $result    .= $tab;
    }
    $result    .= "</ul>";
    $result    .= "</nav>";

    $result    .= "<div id='profile-forms'>";
    $result .= "<input type='hidden' class='no-reset' class='input-text' name='user-id' value='$userId'>";
    $result    .= $html;
    $result    .= "</div>";
    $result    .= "</div>";

    return $result;
}

/**
 * Get the contents of the generics tab
 *
 * @param int        $userId            Wp user id
 *
 * @return    string                    The html
 */
function getGenericsTab($userId)
{
    $family           = new TSJIPPY\FAMILY\Family();

    $accountValidity  = get_user_meta($userId, 'tsjippy_account_validity', true);

    $genericInfoRoles = array_merge(['usermanagement'], ['administrator']);

    $user             = wp_get_current_user();
    $userRoles        = $user->roles;

    $html    = '';
    if (!empty($accountValidity) && $accountValidity != 'unlimited' && !is_numeric($accountValidity)) {
        $removalDate     = date_create($accountValidity);

        ob_start();
        ?>

        <div id='validity-warning' style='border: 3px solid #bd2919; padding: 10px;'>
            <?php
            if (array_intersect($genericInfoRoles, $userRoles)) {
                wp_enqueue_script_module('@tsjippy/user_management');

                ?>
                <form>
                    <input type="hidden" class="no-reset" name="user-id" value="<?php echo esc_attr($userId); ?>">
                    This user account is only valid till <?php echo esc_html(date_format($removalDate, 'd F Y')); ?>
                    <br><br>
                    Change expiry date to
                    <input type="date" name="new-expiry-date" min="<?php echo esc_attr($accountValidity); ?>" style="width:auto; display: initial; padding:0px; margin:0px;">
                    <br>
                    <input type="checkbox" name="unlimited" value="unlimited" style="width:auto; display: initial; padding:0px; margin:0px;">
                    <label for="unlimited"> Check if the useraccount should never expire.</label>
                    <br>
                    <?php echo TSJIPPY\addSaveButton('extend_validity', 'Change validity', '', false); ?>
                </form>
            <?php
            } else {
                ?>
                <p>
                    Your user account will be automatically deactivated on "<?php echo esc_html(date_format($removalDate, 'd F Y')); ?>".
                </p>
                <?php
            }
        ?>
        </div>
        <?php
        $html    .= ob_get_clean();
    }

    $form    = apply_filters('tsjippy-user-management-generics-form', '', $userId);

    if (empty($form)) {
        if ($family->isChild($userId)) {
            $slug   = 'child_generic';
        } else {
            $slug   = 'user_generics';
        }

        $postId = SETTINGS[$slug];

        $html  .= addFormControls($postId, 'generics');
        
        $forms  = new TSJIPPY\FORMS\Forms(postId: $postId, userId: $userId);
        $html    .= $forms->showForm(false);
    } else {
        $html    .= $form;
    }

    return $html;
}
