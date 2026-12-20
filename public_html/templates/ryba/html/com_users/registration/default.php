<?php
/**
 * @package     Joomla.Site
 * @subpackage  com_users
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')->useScript('form.validate');

$db = Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class);

$catQuery = $db->getQuery(true)
    ->select($db->quoteName(['id', 'title', 'path']))
    ->from($db->quoteName('#__categories'))
    ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
    ->where($db->quoteName('published') . ' = 1')
    ->where($db->quoteName('level') . ' = 2')
    ->order($db->quoteName('lft') . ' ASC');
$db->setQuery($catQuery);
$specialtyRows = $db->loadAssocList() ?: [];

$specialties = [];
$repairCategoryIds = [];
$beautyCategoryIds = [];

foreach ($specialtyRows as $row) {
    $id = (int) ($row['id'] ?? 0);
    $title = (string) ($row['title'] ?? '');
    $path = (string) ($row['path'] ?? '');

    if ($id <= 0 || $title === '') {
        continue;
    }

    $isRepair = strpos($path, 'zatochka-remont/') === 0;

    $specialties[] = [
        'id' => $id,
        'title' => $title,
        'type' => $isRepair ? 'repair' : 'beauty',
    ];

    if ($isRepair) {
        $repairCategoryIds[] = $id;
    } else {
        $beautyCategoryIds[] = $id;
    }
}

$allCategoryIds = array_values(array_unique(array_merge($beautyCategoryIds, $repairCategoryIds)));
$servicesByCategory = [];

if ($allCategoryIds !== []) {
    $servicesQuery = $db->getQuery(true)
        ->select($db->quoteName(['id', 'catid', 'title']))
        ->from($db->quoteName('#__content'))
        ->where($db->quoteName('state') . ' = 1')
        ->where($db->quoteName('catid') . ' IN (' . implode(',', array_map('intval', $allCategoryIds)) . ')')
        ->order($db->quoteName('catid') . ' ASC')
        ->order($db->quoteName('title') . ' ASC');
    $db->setQuery($servicesQuery);
    $serviceRows = $db->loadAssocList() ?: [];

    $serviceIds = [];

    foreach ($serviceRows as $row) {
        $serviceId = (int) ($row['id'] ?? 0);
        $catId = (int) ($row['catid'] ?? 0);

        if ($serviceId <= 0 || $catId <= 0) {
            continue;
        }

        $serviceIds[] = $serviceId;

        if (!isset($servicesByCategory[$catId])) {
            $servicesByCategory[$catId] = [];
        }

        $servicesByCategory[$catId][$serviceId] = [
            'id' => $serviceId,
            'title' => (string) ($row['title'] ?? ''),
            'tags' => [],
        ];
    }

    if ($serviceIds !== []) {
        $tagsQuery = $db->getQuery(true)
            ->select([
                $db->quoteName('m.content_item_id', 'content_id'),
                $db->quoteName('t.id', 'tag_id'),
                $db->quoteName('t.title', 'tag_title'),
            ])
            ->from($db->quoteName('#__contentitem_tag_map', 'm'))
            ->join('INNER', $db->quoteName('#__tags', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('m.tag_id'))
            ->where($db->quoteName('m.type_alias') . ' = ' . $db->quote('com_content.article'))
            ->where($db->quoteName('m.content_item_id') . ' IN (' . implode(',', array_map('intval', $serviceIds)) . ')')
            ->where($db->quoteName('t.published') . ' = 1')
            ->order($db->quoteName('t.title') . ' ASC');
        $db->setQuery($tagsQuery);
        $tagRows = $db->loadAssocList() ?: [];

        $serviceCatMap = [];
        foreach ($servicesByCategory as $catId => $services) {
            foreach ($services as $serviceId => $serviceData) {
                $serviceCatMap[$serviceId] = (int) $catId;
            }
        }

        foreach ($tagRows as $tagRow) {
            $contentId = (int) ($tagRow['content_id'] ?? 0);
            $tagId = (int) ($tagRow['tag_id'] ?? 0);
            $tagTitle = (string) ($tagRow['tag_title'] ?? '');
            $catId = $serviceCatMap[$contentId] ?? 0;

            if ($contentId <= 0 || $tagId <= 0 || $catId <= 0 || $tagTitle === '') {
                continue;
            }

            if (!isset($servicesByCategory[$catId][$contentId])) {
                continue;
            }

            $servicesByCategory[$catId][$contentId]['tags'][] = [
                'id' => $tagId,
                'title' => $tagTitle,
            ];
        }
    }

    foreach ($servicesByCategory as $catId => $services) {
        $servicesByCategory[$catId] = array_values($services);
    }
}

$timeOptions = [];
for ($h = 8; $h <= 24; $h++) {
    foreach ([0, 15, 30, 45] as $m) {
        if ($h === 24 && $m > 0) {
            continue;
        }
        $labelH = $h === 24 ? '00' : sprintf('%02d', $h);
        $labelM = sprintf('%02d', $m);
        $timeOptions[] = $labelH . ':' . $labelM;
    }
}

$durationOptions = [];
for ($i = 1; $i <= 12; $i++) {
    $durationOptions[] = $i * 15;
}

$registrationData = is_array($this->data ?? null) ? $this->data : [];
$profileData = is_array($registrationData['profile'] ?? null) ? $registrationData['profile'] : [];
$hasSubmittedData = !empty($registrationData);

$getValue = static function (array $source, string $key, string $fallback = ''): string {
    $v = $source[$key] ?? $fallback;
    return is_scalar($v) ? (string) $v : $fallback;
};

$registrationTypeValue = $getValue($registrationData, 'registration_type', 'client');
require_once __DIR__ . '/../../repair-type-flag.php';
$repairTypeEnabled = ryba_repair_type_enabled();
$allowedRegistrationTypes = $repairTypeEnabled ? ['client', 'master', 'zatochka_remont'] : ['client', 'master'];
if (!in_array($registrationTypeValue, $allowedRegistrationTypes, true)) {
    $registrationTypeValue = 'client';
}

$emailValue = $getValue($registrationData, 'email1');
$nameValue = $getValue($registrationData, 'name');
$password1Value = $getValue($registrationData, 'password1');
$password2Value = $getValue($registrationData, 'password2');
$usernameValue = $getValue($registrationData, 'username', $emailValue);

$phoneValue = $getValue($profileData, 'phone');
$lastnameValue = $getValue($profileData, 'lastname');
$cityValue = $getValue($profileData, 'city');
$regionValue = $getValue($profileData, 'region');
$address1Value = $getValue($profileData, 'address1');
$address2Value = $getValue($profileData, 'address2');
$websiteValue = $getValue($profileData, 'website');
$aboutMeValue = $getValue($profileData, 'aboutme');
$comFieldsRegData = isset($registrationData['com_fields']) && is_array($registrationData['com_fields']) ? $registrationData['com_fields'] : [];
$telegramValue = $getValue($comFieldsRegData, 'telegram');
$maxValue = $getValue($comFieldsRegData, 'max');

$selectedSpecialties = $registrationData['vyberite_spetsialnos'] ?? [];
if (!is_array($selectedSpecialties)) {
    $selectedSpecialties = [];
}
$selectedSpecialties = array_map('intval', $selectedSpecialties);

$selectedWorkDays = $registrationData['work_day'] ?? [];
if (!is_array($selectedWorkDays)) {
    $selectedWorkDays = [];
}
$selectedWorkDays = array_values(array_filter(array_map('intval', $selectedWorkDays), static function (int $day): bool {
    return $day >= 1 && $day <= 7;
}));
$workFromValue = $getValue($registrationData, 'work_from', '');
$workToValue = $getValue($registrationData, 'work_to', '');
$workFromByDay = array_fill(1, 7, '');
$workToByDay = array_fill(1, 7, '');
$postedFromByDay = $registrationData['work_from_by_day'] ?? [];
$postedToByDay = $registrationData['work_to_by_day'] ?? [];
if (is_array($postedFromByDay) || is_array($postedToByDay)) {
    for ($wd = 1; $wd <= 7; $wd++) {
        $workFromByDay[$wd] = is_array($postedFromByDay) && isset($postedFromByDay[$wd]) && is_scalar($postedFromByDay[$wd])
            ? (string) $postedFromByDay[$wd]
            : '';
        $workToByDay[$wd] = is_array($postedToByDay) && isset($postedToByDay[$wd]) && is_scalar($postedToByDay[$wd])
            ? (string) $postedToByDay[$wd]
            : '';
    }
} elseif ($workFromValue !== '' || $workToValue !== '') {
    if (!class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
        $vgWorkScheduleFile = JPATH_PLUGINS . '/user/vigling/src/Helper/WorkScheduleHelper.php';
        if (is_file($vgWorkScheduleFile)) {
            require_once $vgWorkScheduleFile;
        }
    }
    if (class_exists(\Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::class, false)) {
        $parsedRegSchedule = \Joomla\Plugin\User\Vigling\Helper\WorkScheduleHelper::timesByDay(
            json_encode(array_map('strval', $selectedWorkDays)),
            $workFromValue,
            $workToValue
        );
        $workFromByDay = $parsedRegSchedule['from'];
        $workToByDay = $parsedRegSchedule['to'];
    }
}

$days = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье',
];

$specialtiesJson = json_encode($specialties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$servicesJson = json_encode($servicesByCategory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$durationJson = json_encode($durationOptions);
$vgAuthLoginUrl = Route::_('index.php?option=com_users&view=login');
$vgAuthHomeUrl = Route::_('/');
?>
<div class="vg-auth-shell vg-auth-shell--registration" data-vg-design="registration">
	<div class="vg-auth-shell__decor" aria-hidden="true"></div>
	<header class="vg-auth-shell__top">
		<a class="vg-auth-shell__brand" href="<?php echo $vgAuthHomeUrl; ?>">
			<span class="vg-auth-shell__logo-mark" aria-hidden="true">
				<svg viewBox="0 0 32 32" width="26" height="26" focusable="false" aria-hidden="true"><path fill="currentColor" d="M16 3L3 9v14l13 6 13-6V9L16 3zm0 3.2 9.4 4.3v8.6L16 23.4l-9.4-4.3v-8.6L16 6.2z"/></svg>
			</span>
			<span class="vg-auth-shell__logo-name">Vigling</span>
		</a>
	</header>
	<div class="vg-auth-shell__main">
		<div class="vg-auth-shell__sheet">
			<div class="vg-auth-shell__intro">
				<h1 class="vg-auth-shell__title">Создать аккаунт</h1>
				<p class="vg-auth-shell__lead">Клиент или мастер — выберите роль и заполните профиль. Уже есть аккаунт? <a href="<?php echo $vgAuthLoginUrl; ?>">Войти</a></p>
			</div>
<div id="easyprofile" class="test registration legacy-registration<?php echo $this->pageclass_sfx; ?>">
    <?php if ($this->params->get('show_page_heading')) : ?>
    <div class="container header-bot vg-auth-shell__page-heading">
        <h1><?php echo $this->escape($this->params->get('page_heading')); ?></h1>
        <div class="clearFloat"></div>
    </div>
    <?php endif; ?>

    <form id="member-registration" action="<?php echo Route::_('index.php?option=com_users&task=registration.register'); ?>" method="post" class="form-validate form-horizontal well" enctype="multipart/form-data">
        <div class="reg-role-switch" id="registration-type-switch"<?php echo $hasSubmittedData ? ' style="display:none;"' : ''; ?>>
            <button type="button" class="dale reg-role-btn" data-type="client">Клиент</button>
            <button type="button" class="dale reg-role-btn" data-type="master">Мастер</button>
            <?php if ($repairTypeEnabled) : ?>
            <button type="button" class="dale reg-role-btn" data-type="zatochka_remont">Заточка/Ремонт</button>
            <?php endif; ?>
        </div>

        <div id="jsn-form" class="hover clean mini flat z-icons-light z-shadows z-spaced z-tabs horizontal top-compact top"<?php echo $hasSubmittedData ? '' : ' style="display:none;"'; ?>>
        <ul class="z-tabs-nav z-tabs-mobile" style="display:none;">
            <li><a class="z-link" style="text-align:left;"><span class="z-title">Профиль<span></span></span><span class="z-arrow"></span></a></li>
        </ul>
        <i class="z-dropdown-arrow"></i>
        <ul id="jsn-profile-tabs" class="z-tabs-nav z-tabs-desktop reg-step-links">
            <li class="z-tab z-first z-active" data-tab="jsn_default"><a class="z-link reg-step-link" href="#jsn_default">Профиль<span></span></a></li>
            <li class="z-tab" data-tab="jsn_portfolio"><a class="z-link reg-step-link" href="#jsn_portfolio">Портфолио<span></span></a></li>
            <li class="z-tab" data-tab="jsn_spetsialnost"><a class="z-link reg-step-link" href="#jsn_spetsialnost">Специальность<span></span></a></li>
            <li class="z-tab" data-tab="jsn_raspisanie"><a class="z-link reg-step-link" href="#jsn_raspisanie">Расписание<span></span></a></li>
            <li class="z-tab" data-tab="jsn_addinfo"><a class="z-link reg-step-link" href="#jsn_addinfo">Услуги и цены<span></span></a></li>
            <li class="z-tab" data-tab="jsn_courses"><a class="z-link reg-step-link" href="#jsn_courses">Курсы<span></span></a></li>
            <li class="z-tab" data-tab="jsn_searches"><a class="z-link reg-step-link" href="#jsn_searches">Поиск моделей<span></span></a></li>
            <li class="z-tab z-last" data-tab="jsn_login"><a class="z-link reg-step-link" href="#jsn_login">Email и пароль<span></span></a></li>
        </ul>

        <div class="z-container" id="registration-tabs-container">
            <div class="z-content z-active" data-tab="jsn_default" style="display:block;">
                <div class="z-content-inner">
                    <fieldset id="jsn_default" class="jsn-form-fieldset">
                        <legend style="display:none;">Профиль</legend>

                        <div class="control-group avatar-group">
                            <div class="control-label" style="display:none;"><label>Фото профиля</label></div>
                            <div class="controls">
                                <img src="/templates/ryba/images/avatar_upload.png" alt="Фото профиля" class="img_avatar" style="float:left;width:50px;margin-right:10px;border-radius:2px;margin-bottom:5px;" />
                                <input type="file" name="jform[upload_avatar]" id="jform_upload_avatar" accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.heif,image/jpeg,image/png,image/webp,image/gif" data-vigling-manual="1" />
                                <input type="hidden" name="jform[avatar]" id="jform_avatar" value="" />
                                <p class="image-upload-hint" style="margin:6px 0 0;color:#888;font-size:12px;">JPEG, PNG или WebP. Фото сжимается автоматически.</p>
                                <div style="clear:both"></div>
                            </div>
                        </div>

                        <div class="control-group name-group">
                            <div class="control-group firstname-group">
                                <div class="controls">
                                    <input type="text" name="jform[name]" id="jform_name" value="<?php echo $this->escape($nameValue); ?>" class="required" placeholder="Имя" required />
                                </div>
                            </div>
                            <div class="control-group lastname-group">
                                <div class="controls">
                                    <input type="text" name="jform[profile][lastname]" id="jform_lastname" value="<?php echo $this->escape($lastnameValue); ?>" class="required" placeholder="Фамилия" required />
                                </div>
                            </div>
                        </div>

                        <div class="control-group mail-group">
                            <div class="control-group telefon-group">
                                <div class="controls">
                                    <input type="text" name="jform[profile][phone]" id="jform_telefon" value="<?php echo $this->escape($phoneValue); ?>" class="required js-phone-mask" placeholder="Телефон" required />
                                </div>
                            </div>
                            <div class="control-group email1-group">
                                <div class="controls">
                                    <input type="email" name="jform[email1]" id="jform_email1" value="<?php echo $this->escape($emailValue); ?>" class="validate-email required" placeholder="E-mail" required autocomplete="email" />
                                    <div class="message-regex">Почта используется для восстановления аккаунта</div>
                                </div>
                            </div>
                        </div>

                        <div class="address-group form-row m-0">
                            <div class="control-group sity-group">
                                <div class="controls">
                                    <input type="text" name="jform[profile][city]" id="jform_sity" value="<?php echo $this->escape($cityValue); ?>" class="required" placeholder="Город" required />
                                </div>
                            </div>
                            <div class="control-group area-group master-only-field">
                                <div class="controls">
                                    <input type="text" name="jform[profile][region]" id="jform_area" value="<?php echo $this->escape($regionValue); ?>" placeholder="Район" />
                                </div>
                            </div>
                            <div class="control-group street-group master-only-field">
                                <div class="controls">
                                    <input type="text" name="jform[profile][address1]" id="jform_street" value="<?php echo $this->escape($address1Value); ?>" placeholder="Улица" />
                                </div>
                            </div>
                            <div class="control-group house_number-group master-only-field">
                                <div class="controls">
                                    <input type="text" name="jform[profile][address2]" id="jform_house_number" value="<?php echo $this->escape($address2Value); ?>" placeholder="Дом" />
                                </div>
                            </div>
                            <?php
                            $vgShowLabels = false;
                            $vgExtraMasterOnly = true;
                            $vgExtraFieldsPart = 'address';
                            $vgDoorway = '';
                            $vgFloor = '';
                            $vgApartment = '';
                            $vgHomeSelected = [];
                            $vgPaymentSelected = [];
                            $vgChildren = false;
                            include JPATH_ROOT . '/templates/ryba/html/com_users/profile/extra_profile_fields.php';
                            ?>
                        </div>
                        <?php
                        $vgShowLabels = true;
                        $vgExtraMasterOnly = true;
                        $vgExtraFieldsPart = 'options';
                        include JPATH_ROOT . '/templates/ryba/html/com_users/profile/extra_profile_fields.php';
                        ?>

                        <div class="form-row master-only-field social-links-group">
                            <div class="control-group social-link-row">
                                <img src="/templates/ryba/icons/social_icons/vk.svg" alt="Vk" class="social-link-icon">
                                <div class="controls">
                                    <input type="url" name="jform[profile][website]" id="jform_link" value="<?php echo $this->escape($websiteValue); ?>" placeholder="https://vk.com/ваш_id" pattern="^https?://(www\.|m\.)?vk\.com/.+" title="Ссылка должна начинаться с https://vk.com/" />
                                </div>
                            </div>
                            <div class="control-group social-link-row">
                                <img src="/templates/ryba/icons/social_icons/telegram.svg" alt="Telegram" class="social-link-icon">
                                <div class="controls">
                                    <input type="url" name="jform[com_fields][telegram]" id="jform_telegram" value="<?php echo $this->escape($telegramValue); ?>" placeholder="https://t.me/ваш_id" pattern="^https?://(www\.)?t\.me/.+" title="Ссылка должна начинаться с https://t.me/" />
                                </div>
                            </div>
                            <div class="control-group social-link-row">
                                <img src="/templates/ryba/icons/social_icons/max.svg" alt="Max" class="social-link-icon">
                                <div class="controls">
                                    <input type="url" name="jform[com_fields][max]" id="jform_max" value="<?php echo $this->escape($maxValue); ?>" placeholder="https://max.ru/ваш_id" pattern="^https?://(www\.)?max\.ru/.+" title="Ссылка должна начинаться с https://max.ru/" />
                                </div>
                            </div>
                        </div>

                        <div class="control-group o_sebe-group master-only-field">
                            <div class="controls">
                                <textarea name="jform[profile][aboutme]" id="jform_o_sebe" class="input_placeholder" placeholder="О себе"><?php echo $this->escape($aboutMeValue); ?></textarea>
                            </div>
                        </div>

                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_portfolio" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_portfolio" class="jsn-form-fieldset">
                        <legend style="display:none;">Портфолио</legend>
                        <div class="control-group portfolio_field-group">
                            <div class="controls">
                                <img src="/templates/ryba/images/3.png" alt="" class="img_portfolio_field" />
                                <input type="file" name="jform[upload_portfolio_field][]" id="jform_upload_portfolio_field" accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.heif,image/jpeg,image/png,image/webp,image/gif" multiple data-vigling-manual="1" />
                                <input type="hidden" name="jform[portfolio_field]" id="jform_portfolio_field" value="" />
                                <p class="image-upload-hint" style="margin:6px 0 0;color:#888;font-size:12px;">JPEG, PNG или WebP, до 10 фото. Фото сжимается автоматически.</p>
                                <div style="clear:both"></div>
                            </div>
                            <div id="portfolio-preview-list" class="portfolio-preview-list"></div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_spetsialnost" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_spetsialnost" class="jsn-form-fieldset">
                        <legend style="display:none;">Специальность</legend>
                        <div class="control-group vyberite_spetsialnos-group">
                            <div class="controls">
                                <fieldset id="jform_vyberite_spetsialnos" class="required checkboxes" aria-required="true">
                                    <?php foreach ($specialties as $specialty) : ?>
                                    <label for="jform_vyberite_spetsialnos<?php echo (int) $specialty['id']; ?>" class="checkbox" data-type="<?php echo $specialty['type']; ?>">
                                        <input type="checkbox" id="jform_vyberite_spetsialnos<?php echo (int) $specialty['id']; ?>" name="jform[vyberite_spetsialnos][]" value="<?php echo (int) $specialty['id']; ?>" <?php echo in_array((int) $specialty['id'], $selectedSpecialties, true) ? 'checked' : ''; ?> />
                                        <?php echo $this->escape($specialty['title']); ?>
                                    </label>
                                    <?php endforeach; ?>
                                </fieldset>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_raspisanie" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_raspisanie" class="jsn-form-fieldset">
                        <legend style="display:none;">Расписание</legend>
                        <p class="schedule-hint" style="margin:0 0 16px;color:#888;font-size:13px;">Расписание используется для отображения дней и времени вашей работы, оно не обязательно к заполнению, однако без него процесс записи не возможен. Услуги, акции, курсы, поиск моделей будут отображаться в профиле как список ваших услуг, но без возможности записаться.</p>
                        <div class="control-group work_day-group schedule-by-day">
                            <div class="controls">
                                <input type="hidden" name="jform[work_from]" id="jform_work_from" value="" />
                                <input type="hidden" name="jform[work_to]" id="jform_work_to" value="" />
                                <fieldset id="jform_work_day" class="checkboxes schedule-day-list">
                                    <?php foreach ($days as $dayValue => $dayLabel) : ?>
                                    <?php
                                        $dayChecked = in_array((int) $dayValue, $selectedWorkDays, true);
                                        $dayFrom = (string) ($workFromByDay[$dayValue] ?? '');
                                        $dayTo = (string) ($workToByDay[$dayValue] ?? '');
                                    ?>
                                    <div class="schedule-day-row<?php echo $dayChecked ? ' is-active' : ''; ?>">
                                        <label for="jform_work_day<?php echo (int) $dayValue; ?>" class="checkbox schedule-day-label">
                                            <input type="checkbox" class="schedule-day-cb" id="jform_work_day<?php echo (int) $dayValue; ?>" name="jform[work_day][]" value="<?php echo (int) $dayValue; ?>" <?php echo $dayChecked ? 'checked' : ''; ?> />
                                            <?php echo $dayLabel; ?>
                                        </label>
                                        <div class="schedule-day-times">
                                            <label class="schedule-time-label">
                                                <span>Начало</span>
                                                <select class="schedule-from" name="jform[work_from_by_day][<?php echo (int) $dayValue; ?>]" <?php echo $dayChecked ? '' : 'disabled'; ?>>
                                                    <option value="">выбрать</option>
                                                    <?php foreach ($timeOptions as $timeOption) : ?>
                                                    <option value="<?php echo $this->escape($timeOption); ?>" <?php echo $timeOption === $dayFrom ? 'selected' : ''; ?>><?php echo $this->escape($timeOption); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="schedule-time-label">
                                                <span>Конец</span>
                                                <select class="schedule-to" name="jform[work_to_by_day][<?php echo (int) $dayValue; ?>]" <?php echo $dayChecked ? '' : 'disabled'; ?>>
                                                    <option value="">выбрать</option>
                                                    <?php foreach ($timeOptions as $timeOption) : ?>
                                                    <option value="<?php echo $this->escape($timeOption); ?>" <?php echo $timeOption === $dayTo ? 'selected' : ''; ?>><?php echo $this->escape($timeOption); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </fieldset>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_addinfo" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_addinfo" class="jsn-form-fieldset">
                        <legend style="display:none;">Услуги и цены</legend>
                        <div class="control-group prices-group">
                            <div class="controls">
                                <fieldset id="jform_vyberite_usl">Выберите специальность, чтобы добавить услугу</fieldset>
                                <input type="hidden" name="jform[prices]" id="jform_prices" value="" />
                                <input type="hidden" name="jform[stock_prices]" id="jform_stock_prices" value="" />
                                <input type="hidden" name="jform[stocks_price]" id="jform_stocks_price" value="" />
                                <input type="hidden" name="jform[vigling_services_payload]" id="jform_vigling_services_payload" value="" />
                                <input type="hidden" name="jform[vigling_stock_services_payload]" id="jform_vigling_stock_services_payload" value="" />
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_courses" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_courses" class="jsn-form-fieldset">
                        <legend style="display:none;">Курсы</legend>
                        <div class="control-group stock_prices-group">
                            <div class="control-label"><label for="jform_courses_servis">Курсы</label></div>
                            <div class="controls">
                                <fieldset id="jform_courses_servis">Выберите специальность, чтобы добавить курс</fieldset>
                                <input type="hidden" name="jform[vigling_courses_payload]" id="jform_vigling_courses_payload" value="" />
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_searches" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_searches" class="jsn-form-fieldset">
                        <legend style="display:none;">Поиск моделей</legend>
                        <div class="control-group stock_prices-group">
                            <div class="control-label"><label for="jform_searches_servis">Поиск моделей</label></div>
                            <div class="controls">
                                <fieldset id="jform_searches_servis">Выберите специальность, чтобы добавить поиск</fieldset>
                                <input type="hidden" name="jform[vigling_searches_payload]" id="jform_vigling_searches_payload" value="" />
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="z-content" data-tab="jsn_login" style="display:none;">
                <div class="z-content-inner">
                    <fieldset id="jsn_login" class="jsn-form-fieldset">
                        <legend style="display:none;">Email и пароль</legend>
                        <div class="control-group login-email-note">
                            <div class="controls">
                                <div class="message-regex">В качестве email для входа используется почта аккаунта</div>
                            </div>
                        </div>
                        <div class="control-group login-group">
                            <div class="control-group password1-group">
                                <div class="controls">
                                    <div class="password-input-wrap">
                                        <input type="password" name="jform[password1]" id="jform_password1" value="<?php echo $this->escape($password1Value); ?>" class="validate-password required" placeholder="Пароль" required autocomplete="new-password" />
                                        <button type="button" class="password-toggle-btn" data-target="#jform_password1" aria-label="Показать пароль" title="Показать пароль">
                                            <span class="fa fa-eye" aria-hidden="true"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="control-group password2-group">
                                <div class="controls">
                                    <div class="password-input-wrap">
                                        <input type="password" name="jform[password2]" id="jform_password2" value="<?php echo $this->escape($password2Value); ?>" class="validate-password required" placeholder="Повторите пароль" required autocomplete="new-password" />
                                        <button type="button" class="password-toggle-btn" data-target="#jform_password2" aria-label="Показать пароль" title="Показать пароль">
                                            <span class="fa fa-eye" aria-hidden="true"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php echo '<div class="control-group privacy-consent-group">'; ?>
                            <div class="controls">
                                <label class="checkbox privacy-consent-label" for="privacy_consent">
                                    <input type="checkbox" id="privacy_consent" name="privacy_consent" value="1" />
                                    <span class="privacy-text-mobile">
                                        <span class="privacy-line-1">Нажимая «Вперед», я принимаю условия</span>
                                        <span class="privacy-line-2"><a class="z-link" href="/privacy-policy" target="_blank" rel="noopener noreferrer">Политики конфиденциальности</a></span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>
        </div>
        </div>

        <div class="jsn_registration_controls calc__btn"<?php echo $hasSubmittedData ? '' : ' style="display:none;"'; ?>>
            <button type="button" class="dale" id="reg-prev-step" style="display:none;">Назад</button>
            <button type="button" class="dale" id="reg-next-step">Вперед</button>
            <div class="reg-submit-block" id="reg-submit-block" hidden>
                <div id="privacy-consent-error" class="privacy-error privacy-error-box" role="alert" hidden></div>
                <button type="submit" class="dale validate" id="reg-submit" disabled aria-describedby="privacy-consent-error">Зарегистрироваться</button>
            </div><!-- /reg-submit-block -->
            <a class="dale" id="reg-cancel" href="<?php echo Route::_('index.php'); ?>" title="<?php echo Text::_('JCANCEL'); ?>"><?php echo Text::_('JCANCEL'); ?></a>
        </div>

        <input type="hidden" name="jform[username]" id="jform_username" value="<?php echo $this->escape($usernameValue); ?>" />
        <input type="hidden" name="jform[registration_type]" id="jform_registration_type" value="<?php echo $this->escape($registrationTypeValue); ?>" />
        <input type="hidden" name="jform[is_master]" id="jform_is_master" value="0" />
        <input type="hidden" name="jform[recaptcha_token]" id="jform_recaptcha_token" value="" />
        <input type="hidden" name="jform[recaptcha_action]" id="jform_recaptcha_action" value="" />

        <input type="hidden" name="option" value="com_users" />
        <input type="hidden" name="task" value="registration.register" />
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
		</div>
	</div>
</div>

<style>
/*
  Registration step tabs.
  Previous CSS in style-ext.css did not show a frame: tabs.min.css zeros
  border/radius on `a`, and style.css paints `a` with the same #f7cc53 fill.
  This block is in the page HTML (after those files) and draws a ::after
  frame on li.z-tab that the plugin never targets. Fill is white so the
  gold border matches #jform_o_sebe / .input_placeholder (radius 20px).
*/
#easyprofile.registration #jsn-form.flat > ul#jsn-profile-tabs.reg-step-links,
#easyprofile.registration #jsn-form.flat > ul#jsn-profile-tabs.reg-step-links > li.z-tab,
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab {
    position: relative !important;
    overflow: visible !important;
    box-sizing: border-box !important;
    border: 0 none !important;
    background: transparent !important;
    background-color: transparent !important;
}
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab {
    border-radius: 20px !important;
}
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab::after {
    content: "";
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    border: 2px solid #f7cc53;
    border-radius: 20px;
    box-sizing: border-box;
    pointer-events: none;
    z-index: 2;
}
#easyprofile.registration #jsn-form.flat.horizontal.clean > ul#jsn-profile-tabs.z-tabs-nav > li.z-tab > a.z-link.reg-step-link,
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab > a.z-link.reg-step-link {
    position: relative !important;
    z-index: 1;
    height: 32px !important;
    min-height: 32px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 6px 12px !important;
    font-size: 14px !important;
    line-height: 1.1 !important;
    white-space: nowrap !important;
    box-sizing: border-box !important;
    overflow: visible !important;
    border: 0 none !important;
    border-radius: 20px !important;
    background: #fff !important;
    background-color: #fff !important;
    color: #333 !important;
    text-decoration: none !important;
    box-shadow: none !important;
    outline: none !important;
}
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab > a.z-link.reg-step-link:hover,
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab > a.z-link.reg-step-link:focus {
    background: #fff8e1 !important;
    background-color: #fff8e1 !important;
    color: #333 !important;
    text-decoration: none !important;
}
#easyprofile.registration ul#jsn-profile-tabs.reg-step-links > li.z-tab.z-active > a.z-link.reg-step-link {
    background: #bb9a3c !important;
    background-color: #bb9a3c !important;
    color: #000 !important;
}
#easyprofile.registration .schedule-day-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    width: 100%;
    max-width: 520px;
    border: 0;
    margin: 0;
    padding: 0;
}
#easyprofile.registration .schedule-day-row {
    display: block;
    width: 100%;
    box-sizing: border-box;
    padding: 12px 14px;
    border: 1px solid #e3e3e3;
    border-radius: 8px;
    background: #fafafa;
}
#easyprofile.registration .schedule-day-row.is-active {
    background: #fff;
    border-color: #f7cc53;
}
#easyprofile.registration .schedule-day-label {
    display: block;
    margin: 0 0 10px;
    font-weight: 600;
}
#easyprofile.registration .schedule-day-times {
    display: flex;
    flex-direction: row;
    justify-content: space-between;
    align-items: flex-end;
    gap: 12px;
    width: 100%;
}
#easyprofile.registration .schedule-time-label {
    display: flex;
    flex-direction: column;
    flex: 1 1 50%;
    min-width: 0;
    margin: 0;
    font-size: 13px;
    color: #555;
}
#easyprofile.registration .schedule-time-label select {
    width: 100%;
    margin-top: 4px;
    box-sizing: border-box;
}
@media only screen and (max-width: 1020px) {
    #easyprofile.registration .schedule-day-list {
        max-width: 100%;
    }
}

#easyprofile.registration #jform_courses_servis {
    display: block;
}
#easyprofile.registration #jform_courses_servis > label {
    display: block !important;
    position: relative !important;
    width: 100% !important;
    max-width: 520px !important;
    margin: 0 0 34px !important;
    padding: 0 !important;
    font-size: 16px !important;
    line-height: 1.35 !important;
    font-family: "GothamPro-Medium", sans-serif !important;
    font-weight: 500 !important;
    color: #222 !important;
    cursor: default !important;
}
#easyprofile.registration #jform_courses_servis > label:last-child {
    margin-bottom: 0 !important;
}
#easyprofile.registration #jform_courses_servis > label > b {
    display: inline-block !important;
    width: 32px !important;
    height: 32px !important;
    margin-left: 22px !important;
    vertical-align: middle !important;
    background-repeat: no-repeat !important;
    background-position: center !important;
    background-size: 16px 10px !important;
    border-radius: 50% !important;
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.08) !important;
    background-color: #fff !important;
}
#easyprofile.registration #jform_courses_servis > label .flex_wrap {
    display: flex !important;
    flex-direction: column !important;
    align-items: flex-start !important;
    gap: 0 !important;
    margin-top: 0 !important;
    min-height: 0 !important;
}
#easyprofile.registration #jform_courses_servis > label .service_list {
    display: block !important;
    width: 100% !important;
}
#easyprofile.registration #jform_courses_servis > label .service_list:empty {
    display: none !important;
}
#easyprofile.registration #jform_courses_servis .stock_key {
    margin: 12px 0 0 !important;
    width: 37px;
    height: 37px;
    border: 1px solid #000;
    border-radius: 50%;
    cursor: pointer;
    position: relative;
}
#easyprofile.registration #jform_courses_servis .stock_key::before,
#easyprofile.registration #jform_courses_servis .stock_key::after {
    content: "";
    position: absolute;
    left: 50%;
    top: 50%;
    background: #000;
    transform: translate(-50%, -50%);
}
#easyprofile.registration #jform_courses_servis .stock_key::before {
    width: 14px;
    height: 2px;
}
#easyprofile.registration #jform_courses_servis .stock_key::after {
    width: 2px;
    height: 14px;
}
#easyprofile.registration #jform_courses_servis .service__item {
    display: block !important;
    margin: 15px !important;
    padding-bottom: 20px !important;
    position: relative !important;
}
#easyprofile.registration #jform_courses_servis .service__item::after {
    content: "";
    position: absolute;
    display: block;
    background-color: rgba(0, 0, 0, 0.15);
    width: 411px;
    height: 2px;
    bottom: -5px;
}
#easyprofile.registration #jform_courses_servis .service__item .course_desc,
#easyprofile.registration #jform_courses_servis .service__item .course_title,
#easyprofile.registration #jform_courses_servis .service__item .course_media,
#easyprofile.registration #jform_courses_servis .service__item .course_price,
#easyprofile.registration #jform_courses_servis .service__item .course_duration,
#easyprofile.registration #jform_courses_servis .service__item .course_capacity,
#easyprofile.registration #jform_courses_servis .service__item .course_concurrent,
#easyprofile.registration #jform_courses_servis .service__item .course_mode,
#easyprofile.registration #jform_courses_servis .service__item .course_slot {
    display: flex !important;
    align-items: center !important;
    padding: 4px 0 !important;
    gap: 8px;
}
#easyprofile.registration #jform_courses_servis .service__item .course_media {
    align-items: flex-start !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_desc label,
#easyprofile.registration #jform_courses_servis .service__item .course_title label,
#easyprofile.registration #jform_courses_servis .service__item .course_media label,
#easyprofile.registration #jform_courses_servis .service__item .course_price label,
#easyprofile.registration #jform_courses_servis .service__item .course_duration label,
#easyprofile.registration #jform_courses_servis .service__item .course_capacity label,
#easyprofile.registration #jform_courses_servis .service__item .course_concurrent label,
#easyprofile.registration #jform_courses_servis .service__item .course_mode label,
#easyprofile.registration #jform_courses_servis .service__item .course_slot label {
    min-width: 165px;
    padding-right: 8px !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_media .course-media-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    width: 255px;
}
#easyprofile.registration .media-preview-thumb,
.profile-edit .media-preview-thumb {
    position: relative;
    display: inline-block;
    width: 96px;
    height: 96px;
    border-radius: 10px;
    overflow: hidden;
}
#easyprofile.registration .media-preview-thumb[hidden] {
    display: none !important;
}
#easyprofile.registration .media-preview-thumb img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    border: 1px solid #ddd;
    border-radius: 10px;
}
#easyprofile.registration .lk-portfolio-remove,
#easyprofile.registration .portfolio_field-group .preview .lk-portfolio-remove {
    position: absolute;
    right: 6px;
    top: 6px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: none;
    background: rgba(0, 0, 0, 0.65);
    color: #fff;
    font-size: 16px;
    line-height: 1;
    cursor: pointer;
    z-index: 2;
}
#easyprofile.registration .portfolio_field-group .preview {
    position: relative;
}
#easyprofile.registration #jform_courses_servis .service__item .course_price input,
#easyprofile.registration #jform_courses_servis .service__item .course_capacity input,
#easyprofile.registration #jform_courses_servis .service__item .course_concurrent input,
#easyprofile.registration #jform_courses_servis .service__item .course_duration select,
#easyprofile.registration #jform_courses_servis .service__item .course_mode select {
    max-width: 180px !important;
    width: 180px !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_price input,
#easyprofile.registration #jform_courses_servis .service__item .course_capacity input,
#easyprofile.registration #jform_courses_servis .service__item .course_concurrent input {
    max-width: 90px !important;
    width: 90px !important;
    text-align: center;
}
#easyprofile.registration #jform_courses_servis .service__item .course_duration select {
    max-width: 90px !important;
    width: 90px !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_mode,
#easyprofile.registration #jform_courses_servis .service__item .course_slot,
#easyprofile.registration #jform_searches_servis .service__item .search_mode,
#easyprofile.registration #jform_searches_servis .service__item .search_slot,
#easyprofile.registration #jform_courses_servis .service__item,
#easyprofile.registration #jform_searches_servis .service__item {
    overflow: visible !important;
}
#easyprofile.registration .fixed-slot-fields {
    display: flex !important;
    flex-wrap: wrap !important;
    align-items: center !important;
    gap: 8px !important;
    width: 255px;
    max-width: 255px;
    position: relative;
}
#easyprofile.registration .fixed-slot-fields.is-time-open {
    z-index: 4000;
}
#easyprofile.registration .fixed-slot-fields input[type="hidden"] {
    display: none !important;
    width: 0 !important;
    max-width: 0 !important;
    height: 0 !important;
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
    flex: 0 0 0 !important;
}
#easyprofile.registration .fixed-slot-fields input[type="date"] {
    flex: 1 1 140px;
    min-width: 130px;
    max-width: 150px !important;
    width: 150px !important;
    display: inline-block !important;
    height: 34px;
}
#easyprofile.registration .fixed-slot-fields select {
    flex: 0 0 96px;
    width: 96px !important;
    max-width: 96px !important;
    display: inline-block !important;
}
#easyprofile.registration .fixed-slot-time-wrap {
    position: relative;
    flex: 0 0 96px;
    width: 96px !important;
    max-width: 96px !important;
    height: 34px;
    display: inline-block !important;
}
#easyprofile.registration .fixed-slot-time-wrap select {
    width: 96px !important;
    max-width: 96px !important;
    height: 34px;
    pointer-events: none;
}
#easyprofile.registration .fixed-slot-time-toggle {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    padding: 0;
    border: 0 !important;
    border-radius: 0;
    background: transparent;
    opacity: 0;
    cursor: pointer;
    appearance: none;
    -webkit-appearance: none;
}
#easyprofile.registration .fixed-slot-time-grid {
    display: none;
    position: absolute;
    top: calc(100% + 4px);
    left: 0;
    right: auto;
    z-index: 4001;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 6px;
    width: 255px;
    max-width: 100%;
    max-height: 248px;
    overflow-y: auto;
    padding: 8px;
    box-sizing: border-box;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
}
#easyprofile.registration .fixed-slot-time-grid.is-open {
    display: grid !important;
}
#easyprofile.registration .fixed-slot-time-btn {
    display: block;
    width: 100%;
    min-width: 0;
    height: 32px;
    margin: 0;
    padding: 0 2px;
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    background: #fff;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
    color: #000;
    font-family: "GothamPro-Medium", sans-serif;
    font-size: 12px;
    font-weight: 500;
    line-height: 30px;
    text-align: center;
    cursor: pointer;
}
#easyprofile.registration .fixed-slot-time-btn.is-selected {
    background: #f3d378;
    border-color: #f7cc53;
    box-shadow: 0 0 0 2px rgba(247, 204, 83, 0.3);
}
#easyprofile.registration #jform_courses_servis .service__item .course_desc textarea,
#easyprofile.registration #jform_courses_servis .service__item .course_title input {
    max-width: 255px !important;
    width: 255px !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_desc textarea {
    min-height: 96px !important;
    resize: vertical;
}
#easyprofile.registration #jform_courses_servis .service__item .course_media .course-media-file-input {
    max-width: 255px !important;
    width: 255px !important;
}
#easyprofile.registration #jform_courses_servis .service__item .course_media .course-media-current {
    font-size: 13px;
    line-height: 1.35;
    color: #666;
    word-break: break-word;
}
#easyprofile.registration #jform_courses_servis .service__item .stock-remove {
    display: block;
    width: 36px;
    height: 36px;
    border: 1px solid #000;
    border-radius: 50%;
    position: absolute;
    right: -48px;
    top: 0;
    cursor: pointer;
    background: #fff;
}
#easyprofile.registration #jform_courses_servis .service__item .stock-remove::before,
#easyprofile.registration #jform_courses_servis .service__item .stock-remove::after {
    content: "";
    position: absolute;
    left: 50%;
    top: 50%;
    width: 14px;
    height: 2px;
    background: #000;
    transform-origin: center;
}
#easyprofile.registration #jform_courses_servis .service__item .stock-remove::before { transform: translate(-50%, -50%) rotate(45deg); }
#easyprofile.registration #jform_courses_servis .service__item .stock-remove::after { transform: translate(-50%, -50%) rotate(-45deg); }
#easyprofile.registration #jform_courses_servis .service__item .course_mode.is-free .course_slot {
    display: none !important;
}
#easyprofile.registration #jform_courses_servis .service__item:not(.is-free-mode) .course_concurrent,
#easyprofile.registration #jform_courses_servis .service__item:not(.has-capacity) .course_concurrent {
    display: none !important;
}
#easyprofile.registration #jform_searches_servis {
    display: block;
}
#easyprofile.registration #jform_searches_servis > label {
    display: block !important;
    position: relative !important;
    width: 100% !important;
    max-width: 520px !important;
    margin: 0 0 34px !important;
    padding: 0 !important;
    font-size: 16px !important;
    line-height: 1.35 !important;
    font-family: "GothamPro-Medium", sans-serif !important;
    font-weight: 500 !important;
    color: #222 !important;
    cursor: default !important;
}
#easyprofile.registration #jform_searches_servis > label:last-child {
    margin-bottom: 0 !important;
}
#easyprofile.registration #jform_searches_servis > label > b {
    display: inline-block !important;
    width: 32px !important;
    height: 32px !important;
    margin-left: 22px !important;
    vertical-align: middle !important;
    background-repeat: no-repeat !important;
    background-position: center !important;
    background-size: 16px 10px !important;
    border-radius: 50% !important;
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.08) !important;
    background-color: #fff !important;
}
#easyprofile.registration #jform_searches_servis > label .flex_wrap {
    display: flex !important;
    flex-direction: column !important;
    align-items: flex-start !important;
    gap: 0 !important;
    margin-top: 0 !important;
    min-height: 0 !important;
}
#easyprofile.registration #jform_searches_servis > label .service_list {
    display: block !important;
    width: 100% !important;
}
#easyprofile.registration #jform_searches_servis > label .service_list:empty {
    display: none !important;
}
#easyprofile.registration #jform_searches_servis .stock_key,
#easyprofile.registration #jform_searches_servis .service__item .stock-remove {
    width: 37px;
    height: 37px;
    border: 1px solid #000;
    border-radius: 50%;
    cursor: pointer;
    position: relative;
    background: #fff;
}
#easyprofile.registration #jform_searches_servis .stock_key {
    margin: 12px 0 0 !important;
}
#easyprofile.registration #jform_searches_servis .stock_key::before,
#easyprofile.registration #jform_searches_servis .stock_key::after,
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::before,
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::after {
    content: "";
    position: absolute;
    left: 50%;
    top: 50%;
    background: #000;
    transform-origin: center;
}
#easyprofile.registration #jform_searches_servis .stock_key::before {
    width: 14px;
    height: 2px;
    transform: translate(-50%, -50%);
}
#easyprofile.registration #jform_searches_servis .stock_key::after {
    width: 2px;
    height: 14px;
    transform: translate(-50%, -50%);
}
#easyprofile.registration #jform_searches_servis .service__item {
    display: block !important;
    margin: 15px !important;
    padding-bottom: 20px !important;
    position: relative !important;
}
#easyprofile.registration #jform_searches_servis .service__item::after {
    content: "";
    position: absolute;
    display: block;
    background-color: rgba(0, 0, 0, 0.15);
    width: 411px;
    height: 2px;
    bottom: -5px;
}
#easyprofile.registration #jform_searches_servis .service__item .search_desc,
#easyprofile.registration #jform_searches_servis .service__item .search_title,
#easyprofile.registration #jform_searches_servis .service__item .search_media,
#easyprofile.registration #jform_searches_servis .service__item .search_price,
#easyprofile.registration #jform_searches_servis .service__item .search_duration,
#easyprofile.registration #jform_searches_servis .service__item .search_capacity,
#easyprofile.registration #jform_searches_servis .service__item .search_mode,
#easyprofile.registration #jform_searches_servis .service__item .search_slot {
    display: flex !important;
    align-items: center !important;
    padding: 4px 0 !important;
    gap: 8px;
}
#easyprofile.registration #jform_searches_servis .service__item .search_media {
    align-items: flex-start !important;
}
#easyprofile.registration #jform_searches_servis .service__item .search_desc label,
#easyprofile.registration #jform_searches_servis .service__item .search_title label,
#easyprofile.registration #jform_searches_servis .service__item .search_media label,
#easyprofile.registration #jform_searches_servis .service__item .search_price label,
#easyprofile.registration #jform_searches_servis .service__item .search_duration label,
#easyprofile.registration #jform_searches_servis .service__item .search_capacity label,
#easyprofile.registration #jform_searches_servis .service__item .search_mode label,
#easyprofile.registration #jform_searches_servis .service__item .search_slot label {
    min-width: 165px;
    padding-right: 8px !important;
}
#easyprofile.registration #jform_searches_servis .service__item .search_media .search-media-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    width: 255px;
}
#easyprofile.registration #jform_searches_servis .service__item .search_price input,
#easyprofile.registration #jform_searches_servis .service__item .search_capacity input,
#easyprofile.registration #jform_searches_servis .service__item .search_duration select {
    max-width: 90px !important;
    width: 90px !important;
}
#easyprofile.registration #jform_searches_servis .service__item .search_mode select {
    max-width: 180px !important;
    width: 180px !important;
}
#easyprofile.registration #jform_searches_servis .service__item .search_desc textarea,
#easyprofile.registration #jform_searches_servis .service__item .search_title input,
#easyprofile.registration #jform_searches_servis .service__item .search_media .search-media-file-input {
    max-width: 255px !important;
    width: 255px !important;
}
#easyprofile.registration #jform_searches_servis .service__item .search_desc textarea {
    min-height: 96px !important;
    resize: vertical;
}
#easyprofile.registration #jform_searches_servis .service__item .search_media .search-media-current {
    font-size: 13px;
    line-height: 1.35;
    color: #666;
    word-break: break-word;
}
#easyprofile.registration #jform_searches_servis .service__item .stock-remove {
    display: block;
    width: 36px;
    height: 36px;
    position: absolute;
    right: -48px;
    top: 0;
}
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::before,
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::after {
    width: 14px;
    height: 2px;
}
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::before { transform: translate(-50%, -50%) rotate(45deg); }
#easyprofile.registration #jform_searches_servis .service__item .stock-remove::after { transform: translate(-50%, -50%) rotate(-45deg); }
#easyprofile.registration #jform_searches_servis .service__item .search_mode.is-free .search_slot {
    display: none !important;
}
@media (max-width: 820px) {
    #easyprofile.registration #jform_courses_servis > label {
        max-width: 100% !important;
        margin-bottom: 28px !important;
    }
    #easyprofile.registration #jform_courses_servis > label > b {
        margin-left: 12px !important;
    }
    #easyprofile.registration #jform_courses_servis > label .flex_wrap,
    #easyprofile.registration #jform_courses_servis > label .service_list {
        width: 100% !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 12px 0 22px !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item::after {
        left: 0 !important;
        right: 0 !important;
        width: 100% !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item .course_desc,
    #easyprofile.registration #jform_courses_servis .service__item .course_title,
    #easyprofile.registration #jform_courses_servis .service__item .course_media,
    #easyprofile.registration #jform_courses_servis .service__item .course_price,
    #easyprofile.registration #jform_courses_servis .service__item .course_duration,
    #easyprofile.registration #jform_courses_servis .service__item .course_capacity,
    #easyprofile.registration #jform_courses_servis .service__item .course_concurrent,
    #easyprofile.registration #jform_courses_servis .service__item .course_mode,
    #easyprofile.registration #jform_courses_servis .service__item .course_slot {
        flex-direction: column !important;
        align-items: flex-start !important;
        gap: 8px !important;
        padding: 0 0 12px !important;
        width: 100% !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item .course_desc label,
    #easyprofile.registration #jform_courses_servis .service__item .course_title label,
    #easyprofile.registration #jform_courses_servis .service__item .course_media label,
    #easyprofile.registration #jform_courses_servis .service__item .course_price label,
    #easyprofile.registration #jform_courses_servis .service__item .course_duration label,
    #easyprofile.registration #jform_courses_servis .service__item .course_capacity label,
    #easyprofile.registration #jform_courses_servis .service__item .course_concurrent label,
    #easyprofile.registration #jform_courses_servis .service__item .course_mode label,
    #easyprofile.registration #jform_courses_servis .service__item .course_slot label {
        min-width: 0 !important;
        width: 100% !important;
        padding-right: 0 !important;
    }
    #easyprofile.registration .fixed-slot-fields {
        width: 100% !important;
        max-width: 100% !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item .course_media .course-media-field,
    #easyprofile.registration #jform_courses_servis .service__item .course_desc textarea,
    #easyprofile.registration #jform_courses_servis .service__item .course_title input,
    #easyprofile.registration #jform_courses_servis .service__item .course_media input,
    #easyprofile.registration #jform_courses_servis .service__item .course_media .course-media-file-input,
    #easyprofile.registration #jform_courses_servis .service__item .course_price input,
    #easyprofile.registration #jform_courses_servis .service__item .course_capacity input,
    #easyprofile.registration #jform_courses_servis .service__item .course_concurrent input,
    #easyprofile.registration #jform_courses_servis .service__item .course_duration select,
    #easyprofile.registration #jform_courses_servis .service__item .course_mode select {
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_courses_servis .service__item .stock-remove {
        position: relative !important;
        right: auto !important;
        top: auto !important;
        margin: 4px 0 0 !important;
    }
    #easyprofile.registration #jform_searches_servis > label {
        max-width: 100% !important;
        margin-bottom: 28px !important;
    }
    #easyprofile.registration #jform_searches_servis > label > b {
        margin-left: 12px !important;
    }
    #easyprofile.registration #jform_searches_servis > label .flex_wrap,
    #easyprofile.registration #jform_searches_servis > label .service_list {
        width: 100% !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 12px 0 22px !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item::after {
        left: 0 !important;
        right: 0 !important;
        width: 100% !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item .search_desc,
    #easyprofile.registration #jform_searches_servis .service__item .search_title,
    #easyprofile.registration #jform_searches_servis .service__item .search_media,
    #easyprofile.registration #jform_searches_servis .service__item .search_price,
    #easyprofile.registration #jform_searches_servis .service__item .search_duration,
    #easyprofile.registration #jform_searches_servis .service__item .search_capacity,
    #easyprofile.registration #jform_searches_servis .service__item .search_mode,
    #easyprofile.registration #jform_searches_servis .service__item .search_slot {
        flex-direction: column !important;
        align-items: flex-start !important;
        gap: 8px !important;
        padding: 0 0 12px !important;
        width: 100% !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item .search_desc label,
    #easyprofile.registration #jform_searches_servis .service__item .search_title label,
    #easyprofile.registration #jform_searches_servis .service__item .search_media label,
    #easyprofile.registration #jform_searches_servis .service__item .search_price label,
    #easyprofile.registration #jform_searches_servis .service__item .search_duration label,
    #easyprofile.registration #jform_searches_servis .service__item .search_capacity label,
    #easyprofile.registration #jform_searches_servis .service__item .search_mode label,
    #easyprofile.registration #jform_searches_servis .service__item .search_slot label {
        min-width: 0 !important;
        width: 100% !important;
        padding-right: 0 !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item .search_media .search-media-field,
    #easyprofile.registration #jform_searches_servis .service__item .search_desc textarea,
    #easyprofile.registration #jform_searches_servis .service__item .search_title input,
    #easyprofile.registration #jform_searches_servis .service__item .search_media input,
    #easyprofile.registration #jform_searches_servis .service__item .search_media .search-media-file-input,
    #easyprofile.registration #jform_searches_servis .service__item .search_price input,
    #easyprofile.registration #jform_searches_servis .service__item .search_capacity input,
    #easyprofile.registration #jform_searches_servis .service__item .search_duration select,
    #easyprofile.registration #jform_searches_servis .service__item .search_mode select {
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
    }
    #easyprofile.registration #jform_searches_servis .service__item .stock-remove {
        position: relative !important;
        right: auto !important;
        top: auto !important;
        margin: 4px 0 0 !important;
    }
}
@media (max-width: 768px) {
    #easyprofile.registration #jsn_login .privacy-line-1,
    #easyprofile.registration #jsn_login .privacy-line-2 {
        display: block;
    }
}
</style>

<script src="/templates/ryba/js/vigling-image-upload.js"></script>
<script>
window.viglingRegistrationSpecialties = <?php echo $specialtiesJson ?: '[]'; ?>;
window.viglingRegistrationServicesByCategory = <?php echo $servicesJson ?: '{}'; ?>;
window.viglingRegistrationDurations = <?php echo $durationJson ?: '[]'; ?>;

document.addEventListener('DOMContentLoaded', function () {
    var $ = window.jQuery;
    if (!$) {
        return;
    }

    window.Joomla = window.Joomla || {};
    if (typeof window.Joomla.renderMessages !== 'function') {
        window.Joomla.renderMessages = function () {};
    }

    var form = $('#member-registration');
    if (!form.length) {
        return;
    }
    form.find('#jsn_default input[placeholder], #jsn_login input[placeholder]').each(function () {
        var $inp = $(this);
        var ph = $inp.attr('placeholder');
        if (!ph) {
            return;
        }
        var $c = $inp.closest('.controls');
        if ($c.length && !$c.attr('data-vg-label')) {
            $c.attr('data-vg-label', ph);
        }
    });
    if (window.ViglingImageUpload) {
        window.ViglingImageUpload.bind(form[0]);
    }

    var typeButtons = $('.reg-role-btn');
    var typeSwitch = $('#registration-type-switch');
    var tabsNav = $('#jsn-profile-tabs');
    var tabsContainer = $('#registration-tabs-container');
    var tabContents = tabsContainer.find('.z-content');
    var tabsRoot = $('#jsn-form');
    var controlsBar = $('.jsn_registration_controls');
    var typeInput = $('#jform_registration_type');
    var isMasterInput = $('#jform_is_master');
    var emailInput = $('#jform_email1');
    var usernameInput = $('#jform_username');
    var phoneInput = $('#jform_telefon');
    var avatarInput = $('#jform_upload_avatar');
    var avatarImage = $('.avatar-group .img_avatar');
    var portfolioInput = $('#jform_upload_portfolio_field');
    var portfolioGroup = $('#jsn_portfolio .portfolio_field-group');
    var MAX_PORTFOLIO_FILES = 10;
    var MAX_IMAGE_SIZE_BYTES = 20 * 1024 * 1024;
    var selectedPortfolioFiles = [];
    var storageKey = 'vigling_registration_state_v3';
    var storageKeys = ['vigling_registration_state_v3', 'vigling_registration_state_v2', 'vigling_registration_state_v1'];

    var tabsByType = {
        client: ['jsn_default', 'jsn_login'],
        master: ['jsn_default', 'jsn_portfolio', 'jsn_spetsialnost', 'jsn_raspisanie', 'jsn_addinfo', 'jsn_courses', 'jsn_searches', 'jsn_login'],
        zatochka_remont: ['jsn_default', 'jsn_portfolio', 'jsn_spetsialnost', 'jsn_raspisanie', 'jsn_addinfo', 'jsn_courses', 'jsn_searches', 'jsn_login']
    };

    var masterValueByType = {
        client: '0',
        master: '1',
        zatochka_remont: '2'
    };

    var currentType = typeInput.val() || 'client';
    var currentTab = 'jsn_default';
    var typeSelectionLocked = <?php echo $hasSubmittedData ? 'true' : 'false'; ?>;
    var hasSubmittedData = <?php echo $hasSubmittedData ? 'true' : 'false'; ?>;
    var recaptchaSubmitBypass = false;
    var recaptchaSubmitInFlight = false;

    function safeParseJson(raw, fallback) {
        try {
            return JSON.parse(raw);
        } catch (e) {
            return fallback;
        }
    }

    function tabsForCurrentType() {
        return tabsByType[currentType] || tabsByType.client;
    }

    function showRecaptchaError() {
        var message = 'Подтвердите, что вы не робот';
        if (window.ViglingNotify && typeof window.ViglingNotify.error === 'function') {
            window.ViglingNotify.error(message, { timeout: 6000 });
            return;
        }
        if (window.Joomla && typeof window.Joomla.renderMessages === 'function') {
            window.Joomla.renderMessages({ error: [message] });
            return;
        }
        window.alert(message);
    }

    function setTab(tabId) {
        var allowed = tabsForCurrentType();
        if (allowed.indexOf(tabId) === -1) {
            tabId = allowed[0];
        }
        currentTab = tabId;

        tabsNav.find('li').each(function () {
            var li = $(this);
            var id = String(li.data('tab'));
            if (allowed.indexOf(id) === -1) {
                li.hide();
            } else {
                li.show();
                li.toggleClass('z-active', id === tabId);
            }
        });

        tabContents.each(function () {
            var block = $(this);
            var id = String(block.data('tab'));
            var isVisible = id === tabId && allowed.indexOf(id) !== -1;
            block.toggleClass('z-active', isVisible);
            if (isVisible) {
                block.css({
                    display: 'block',
                    position: 'relative',
                    left: '0',
                    top: '0',
                    opacity: '1',
                    height: 'auto',
                    overflow: 'visible'
                });
            } else {
                block.css({
                    display: 'none',
                    position: 'absolute',
                    left: '0',
                    top: '0',
                    opacity: '0',
                    height: '100%',
                    overflow: 'hidden'
                });
            }
        });

        updateTabsContainerHeight();
        if (tabId === 'jsn_login') {
            $('#jsn_login .login-group, #jsn_login .password1-group, #jsn_login .password2-group').css('display', 'block');
            $('#jsn_login .privacy-consent-group').css({
                display: 'flex',
                visibility: 'visible',
                opacity: '1'
            });
            updateTabsContainerHeight();
        }

        syncStepButtons();
        syncPrivacyConsentError();
        persistDraftState();
    }

    function updateTabsContainerHeight() {
        var activeBlock = tabsContainer.find('.z-content.z-active');
        if (!activeBlock.length) {
            tabsContainer.css('height', 'auto');
            return;
        }
        window.requestAnimationFrame(function () {
            tabsContainer.css('height', Math.ceil(activeBlock.outerHeight(true)) + 'px');
        });
    }

    function normalizeRegistrationCancelLink() {
        var formEl = form.get(0);
        var links = $('[id="reg-cancel"]');
        if (links.length > 1) {
            links.slice(1).remove();
        }
        var link = $('#reg-cancel').first();
        if (!link.length) {
            return;
        }
        link.find('input').each(function () {
            if (formEl) {
                formEl.appendChild(this);
            }
        });
        if ($.trim(link.text()) === '') {
            link.text('Отменить');
        }
    }

    function stripStrayRegistrationControlText() {
        var root = controlsBar.get(0);
        if (!root) {
            return;
        }
        var node = root.firstChild;
        while (node) {
            var next = node.nextSibling;
            if (node.nodeType === 3 && String(node.nodeValue || '').replace(/\s+/g, '') !== '') {
                root.removeChild(node);
            }
            node = next;
        }
        normalizeRegistrationCancelLink();
    }

    function isFinalRegistrationStep() {
        var allowed = tabsForCurrentType();
        return allowed.indexOf(currentTab) === allowed.length - 1;
    }

    function syncStepButtons() {
        var allowed = tabsForCurrentType();
        var idx = allowed.indexOf(currentTab);
        var isFinal = isFinalRegistrationStep();
        var isLoginStep = currentTab === 'jsn_login';

        $('#reg-prev-step').toggle(idx > 0);
        controlsBar.toggleClass('is-final-step', isFinal);
        controlsBar.toggleClass('is-login-step', isLoginStep);

        if (isFinal) {
            $('#reg-next-step').attr('hidden', true);
            $('#reg-submit-block').removeAttr('hidden');
            $('#reg-submit').prop('disabled', false).removeAttr('hidden');
        } else {
            $('#reg-next-step').removeAttr('hidden');
            $('#reg-submit-block').attr('hidden', true);
            $('#reg-submit').prop('disabled', true);
            hidePrivacyConsentError();
        }
        stripStrayRegistrationControlText();
    }

    function syncTypeButtons() {
        typeButtons.each(function () {
            var btn = $(this);
            btn.toggleClass('active', btn.data('type') === currentType);
        });
    }

    function lockTypeSelection() {
        typeSelectionLocked = true;
        typeSwitch.hide();
        tabsRoot.show();
        controlsBar.show();
        setTab(tabsForCurrentType()[0]);
    }

    function setMasterFieldsRequired(isRequired) {
        var fields = ['#jform_area', '#jform_street', '#jform_house_number'];
        fields.forEach(function (selector) {
            var el = $(selector);
            if (!el.length) {
                return;
            }
            el.prop('required', isRequired);
            el.closest('.control-group').toggleClass('required', isRequired);
        });
    }

    function filterSpecialtiesByType() {
        var isRepair = currentType === 'zatochka_remont';
        $('#jform_vyberite_spetsialnos > label').each(function () {
            var item = $(this);
            var type = item.data('type');
            var isVisible = (isRepair && type === 'repair') || (!isRepair && type === 'beauty');
            item.toggle(isVisible);
            if (!isVisible) {
                item.find('input[type="checkbox"]').prop('checked', false);
                item.removeClass('active');
            }
        });
        syncSpecialtyActiveState();
        renderServiceBuilders();
        renderCourseBuilders();
        renderSearchBuilders();
    }

    function syncSpecialtyActiveState() {
        $('#jform_vyberite_spetsialnos > label').each(function () {
            var item = $(this);
            var checked = item.find('input[type="checkbox"]').prop('checked');
            item.toggleClass('active', !!checked);
        });
    }

    function setType(nextType) {
        if (!tabsByType[nextType]) {
            nextType = 'client';
        }
        currentType = nextType;
        typeInput.val(nextType);
        isMasterInput.val(masterValueByType[nextType] || '0');

        var isClient = nextType === 'client';
        $('.master-only-field').toggle(!isClient);
        setMasterFieldsRequired(!isClient);
        syncTypeButtons();
        filterSpecialtiesByType();
        setTab(tabsForCurrentType()[0]);
        persistDraftState();
    }

    function selectedSpecialtyIds() {
        var ids = [];
        $('#jform_vyberite_spetsialnos input[type="checkbox"]:checked').each(function () {
            var id = parseInt(this.value, 10);
            if (!isNaN(id)) {
                ids.push(id);
            }
        });
        return ids;
    }

    function serviceOptionsHtml(categoryId) {
        var servicesMap = window.viglingRegistrationServicesByCategory || {};
        var items = servicesMap[String(categoryId)] || servicesMap[categoryId] || [];
        var html = '<option value="">Выберите услугу...</option>';
        items.forEach(function (service) {
            if (Array.isArray(service.tags) && service.tags.length) {
                service.tags.forEach(function (tag) {
                    html += '<option value="' + service.id + '-' + tag.id + '">' + service.title + ' / ' + tag.title + '</option>';
                });
            } else {
                html += '<option value="' + service.id + '">' + service.title + '</option>';
            }
        });
        return html;
    }

    function durationOptionsHtml() {
        var values = window.viglingRegistrationDurations || [];
        var html = '';
        values.forEach(function (v) {
            html += '<option value="' + v + '">' + v + '</option>';
        });
        return html;
    }

    function renderServiceBuilders() {
        var holder = $('#jform_vyberite_usl');
        var ids = selectedSpecialtyIds();

        if (!ids.length) {
            holder.html('Выберите специальность, чтобы добавить услугу');
            updateTabsContainerHeight();
            return;
        }

        var labelsById = {};
        $('#jform_vyberite_spetsialnos input[type="checkbox"]').each(function () {
            labelsById[parseInt(this.value, 10)] = $(this).closest('label').text().trim();
        });

        var html = '';
        ids.forEach(function (catId) {
            html += '<label class="checkbox type_master_open" data-id="' + catId + '">';
            html += labelsById[catId] || ('Категория #' + catId);
            html += '<b></b>';
            html += '<div class="flex_wrap">';
            html += '<div class="service_list"></div>';
            html += '<button type="button" class="btn-add-service dale">Добавить услугу</button>';
            html += '</div>';
            html += '</label>';
        });

        holder.html(html);
        updateTabsContainerHeight();
        persistDraftState();
    }

    function renderCourseBuilders() {
        var holder = $('#jform_courses_servis');
        var ids = selectedSpecialtyIds();

        if (!holder.length) {
            return;
        }

        if (!ids.length) {
            holder.html('Выберите специальность, чтобы добавить курс');
            updateTabsContainerHeight();
            return;
        }

        var labelsById = {};
        $('#jform_vyberite_spetsialnos input[type="checkbox"]').each(function () {
            labelsById[parseInt(this.value, 10)] = $(this).closest('label').text().trim();
        });

        var html = '';
        ids.forEach(function (catId) {
            html += '<label class="checkbox type_master_open type_master_closed" data-id="' + catId + '">';
            html += labelsById[catId] || ('Категория #' + catId);
            html += '<b></b>';
            html += '<div class="flex_wrap">';
            html += '<div class="service_list"></div>';
            html += '<div class="stock_key" title="Добавить курс"></div>';
            html += '</div>';
            html += '</label>';
        });

        holder.html(html);
        updateTabsContainerHeight();
        persistDraftState();
    }

    function renderSearchBuilders() {
        var holder = $('#jform_searches_servis');
        var ids = selectedSpecialtyIds();

        if (!holder.length) {
            return;
        }

        if (!ids.length) {
            holder.html('Выберите специальность, чтобы добавить поиск');
            updateTabsContainerHeight();
            return;
        }

        var labelsById = {};
        $('#jform_vyberite_spetsialnos input[type="checkbox"]').each(function () {
            labelsById[parseInt(this.value, 10)] = $(this).closest('label').text().trim();
        });

        var html = '';
        ids.forEach(function (catId) {
            html += '<label class="checkbox type_master_open type_master_closed" data-id="' + catId + '">';
            html += labelsById[catId] || ('Категория #' + catId);
            html += '<b></b>';
            html += '<div class="flex_wrap">';
            html += '<div class="service_list"></div>';
            html += '<div class="stock_key" title="Добавить поиск"></div>';
            html += '</div>';
            html += '</label>';
        });

        holder.html(html);
        updateTabsContainerHeight();
        persistDraftState();
    }

    function basenameFromPath(path) {
        var raw = String(path || '').trim();
        if (!raw) {
            return '';
        }
        var parts = raw.split('/');
        return parts.length ? parts[parts.length - 1] : raw;
    }
    function mediaUrlFromPath(path) {
        var raw = String(path || '').trim();
        if (!raw) {
            return '';
        }
        var rel = raw;
        if (/^https?:\/\//i.test(raw)) {
            try {
                rel = new URL(raw).pathname || '';
            } catch (e) {
                rel = raw;
            }
        }
        rel = String(rel || '').replace(/^\/+/, '').replace(/\\/g, '/');
        if (/^images\/(course|search)\//i.test(rel) && !/_t\.(jpe?g|png|webp|gif)$/i.test(rel)) {
            return '/' + rel.replace(/\.(jpe?g|png|webp|gif)$/i, '_t.jpg');
        }
        if (/^https?:\/\//i.test(raw) || raw.charAt(0) === '/') {
            return raw;
        }
        return '/' + rel;
    }
    function updateMediaPreview($row, file, existingPath) {
        if (!$row || !$row.length) {
            return;
        }
        var thumb = $row.find('.media-preview-thumb')[0];
        var img = thumb ? thumb.querySelector('img') : null;
        if (!thumb || !img) {
            return;
        }
        if (thumb._objectUrl) {
            try { URL.revokeObjectURL(thumb._objectUrl); } catch (e) {}
            thumb._objectUrl = '';
        }
        if (file) {
            var objectUrl = URL.createObjectURL(file);
            thumb._objectUrl = objectUrl;
            img.src = objectUrl;
            thumb.hidden = false;
            return;
        }
        if (existingPath) {
            img.src = mediaUrlFromPath(existingPath);
            thumb.hidden = false;
            return;
        }
        img.removeAttribute('src');
        thumb.hidden = true;
    }
    function clearMediaSelection($row) {
        if (!$row || !$row.length) {
            return;
        }
        var fileInput = $row.find('.course-media-file-input, .search-media-file-input')[0];
        var hiddenInput = $row.find('.course-media-input, .search-media-input');
        if (fileInput) {
            fileInput.value = '';
        }
        if (hiddenInput.length) {
            hiddenInput.val('');
        }
        if ($row.find('.course-media-file-input').length) {
            syncCourseMediaState($row);
        } else {
            syncSearchMediaState($row);
        }
    }

    function formatDatetimeLocal(value) {
        var raw = String(value || '').trim();
        if (!raw) {
            return '';
        }
        if (raw.indexOf('T') !== -1 && raw.indexOf(' ') === -1) {
            return snapDatetimeLocalMinutes(raw.slice(0, 16));
        }
        var iso = raw.replace(' ', 'T');
        if (iso.length === 16) {
            iso += ':00';
        }
        var date = new Date(iso + 'Z');
        if (Number.isNaN(date.getTime())) {
            return snapDatetimeLocalMinutes(raw.replace(' ', 'T').slice(0, 16));
        }
        var y = date.getFullYear();
        var m = String(date.getMonth() + 1).padStart(2, '0');
        var d = String(date.getDate()).padStart(2, '0');
        var h = String(date.getHours()).padStart(2, '0');
        var i = String(date.getMinutes()).padStart(2, '0');
        return snapDatetimeLocalMinutes(y + '-' + m + '-' + d + 'T' + h + ':' + i);
    }
    function snapDatetimeLocalMinutes(value) {
        var raw = String(value || '').trim();
        if (!raw) {
            return '';
        }
        var match = raw.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})/);
        if (!match) {
            return raw.slice(0, 16);
        }
        var day = match[1];
        var hour = parseInt(match[2], 10);
        var minute = parseInt(match[3], 10);
        if (isNaN(hour) || isNaN(minute)) {
            return raw.slice(0, 16);
        }
        var snapped = Math.round(minute / 15) * 15;
        if (snapped === 60) {
            snapped = 0;
            hour += 1;
        }
        if (hour >= 24) {
            hour = 0;
            var next = new Date(parseInt(day.slice(0, 4), 10), parseInt(day.slice(5, 7), 10) - 1, parseInt(day.slice(8, 10), 10));
            if (!Number.isNaN(next.getTime())) {
                next.setDate(next.getDate() + 1);
                day = next.getFullYear() + '-' + String(next.getMonth() + 1).padStart(2, '0') + '-' + String(next.getDate()).padStart(2, '0');
            }
        }
        return day + 'T' + String(hour).padStart(2, '0') + ':' + String(snapped).padStart(2, '0');
    }
    function parseLocalDateTime(value) {
        var raw = snapDatetimeLocalMinutes(value);
        var match = raw.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/);
        if (!match) {
            return null;
        }
        var date = new Date(
            parseInt(match[1], 10),
            parseInt(match[2], 10) - 1,
            parseInt(match[3], 10),
            parseInt(match[4], 10),
            parseInt(match[5], 10),
            0
        );
        return Number.isNaN(date.getTime()) ? null : date;
    }
    function quarterHourTimeOptionsHtml(selected) {
        var html = '<option value="">Время</option>';
        var hour;
        var minute;
        var value;
        for (hour = 0; hour < 24; hour += 1) {
            for (minute = 0; minute < 60; minute += 15) {
                value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                html += '<option value="' + value + '"' + (selected === value ? ' selected' : '') + '>' + value + '</option>';
            }
        }
        return html;
    }
    function quarterHourTimeGridHtml(selected) {
        var html = '<span class="fixed-slot-time-grid" role="listbox" aria-label="Время">';
        var hour;
        var minute;
        var value;
        var on;
        for (hour = 0; hour < 24; hour += 1) {
            for (minute = 0; minute < 60; minute += 15) {
                value = String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0');
                on = selected === value;
                html += '<button type="button" class="fixed-slot-time-btn' + (on ? ' is-selected' : '') + '" data-time="' + value + '" role="option" aria-selected="' + (on ? 'true' : 'false') + '">' + value + '</button>';
            }
        }
        html += '</span>';
        return html;
    }
    function syncFixedSlotTimeGrid(wrap, time) {
        if (!wrap) {
            return;
        }
        var selected = String(time || '');
        wrap.querySelectorAll('.fixed-slot-time-btn').forEach(function (btn) {
            var on = btn.getAttribute('data-time') === selected;
            btn.classList.toggle('is-selected', on);
            btn.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }
    function setFixedSlotTimeExpanded(fields, open) {
        var value = open ? 'true' : 'false';
        if (!fields) {
            return;
        }
        var sel = fields.querySelector('.course-slot-time, .search-slot-time');
        if (sel) {
            sel.setAttribute('aria-expanded', value);
        }
        var toggle = fields.querySelector('.fixed-slot-time-toggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', value);
        }
    }
    function closeFixedSlotTimeGrids(except) {
        document.querySelectorAll('.fixed-slot-time-grid.is-open').forEach(function (grid) {
            if (grid === except) {
                return;
            }
            grid.classList.remove('is-open');
            var fields = grid.closest('.fixed-slot-fields');
            if (fields) {
                fields.classList.remove('is-time-open');
            }
            setFixedSlotTimeExpanded(fields, false);
        });
    }
    function openFixedSlotTimeGrid(wrap, timeSelect, grid) {
        if (!grid) {
            return;
        }
        closeFixedSlotTimeGrids(grid);
        var fields = grid.closest('.fixed-slot-fields');
        grid.classList.add('is-open');
        if (fields) {
            fields.classList.add('is-time-open');
        }
        setFixedSlotTimeExpanded(fields, true);
        syncFixedSlotTimeGrid(wrap, timeSelect ? timeSelect.value : '');
        var on = grid.querySelector('.fixed-slot-time-btn.is-selected');
        if (on && on.scrollIntoView) {
            on.scrollIntoView({ block: 'nearest' });
        }
    }
    function bindFixedSlotTimeGridDocument() {
        if (document.documentElement.getAttribute('data-fixed-slot-grid-bound') === '1') {
            return;
        }
        document.documentElement.setAttribute('data-fixed-slot-grid-bound', '1');
        document.addEventListener('mousedown', function (e) {
            var t = e.target;
            if (t && t.closest && (t.closest('.fixed-slot-time-grid') || t.closest('.fixed-slot-time-wrap') || t.closest('select.course-slot-time') || t.closest('select.search-slot-time'))) {
                return;
            }
            closeFixedSlotTimeGrids();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeFixedSlotTimeGrids();
            }
        });
    }
    function ensureFixedSlotTimeGrid(wrap, timeSelect) {
        if (!wrap || !timeSelect) {
            return;
        }
        bindFixedSlotTimeGridDocument();
        var fields = wrap.querySelector('.fixed-slot-fields') || timeSelect.parentNode;
        var grid = wrap.querySelector('.fixed-slot-time-grid');
        var holder;
        var timeWrap = timeSelect.closest('.fixed-slot-time-wrap');
        var toggle;
        if (!timeWrap) {
            timeWrap = document.createElement('span');
            timeWrap.className = 'fixed-slot-time-wrap';
            if (timeSelect.parentNode) {
                timeSelect.parentNode.insertBefore(timeWrap, timeSelect);
            }
            timeWrap.appendChild(timeSelect);
        }
        toggle = timeWrap.querySelector('.fixed-slot-time-toggle');
        if (!toggle) {
            toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'fixed-slot-time-toggle';
            toggle.setAttribute('aria-haspopup', 'listbox');
            toggle.setAttribute('aria-label', 'Время');
            toggle.setAttribute('aria-expanded', 'false');
            timeWrap.appendChild(toggle);
        }
        if (!grid) {
            holder = document.createElement('span');
            holder.innerHTML = quarterHourTimeGridHtml(timeSelect.value);
            grid = holder.firstChild;
            if (fields) {
                fields.appendChild(grid);
            }
        } else if (fields && grid.parentNode !== fields) {
            fields.appendChild(grid);
        }
        timeSelect.setAttribute('tabindex', '-1');
        timeSelect.setAttribute('aria-hidden', 'true');
        timeSelect.setAttribute('aria-haspopup', 'listbox');
        if (timeSelect.getAttribute('aria-expanded') !== 'true') {
            timeSelect.setAttribute('aria-expanded', 'false');
        }
        if (grid.getAttribute('data-grid-bound') !== '1') {
            grid.setAttribute('data-grid-bound', '1');
            grid.addEventListener('click', function (e) {
                var btn = e.target && e.target.closest ? e.target.closest('.fixed-slot-time-btn') : null;
                if (!btn || !grid.contains(btn)) {
                    return;
                }
                e.preventDefault();
                timeSelect.value = btn.getAttribute('data-time') || '';
                timeSelect.dispatchEvent(new Event('change', { bubbles: true }));
                syncFixedSlotTimeGrid(wrap, timeSelect.value);
                closeFixedSlotTimeGrids();
            });
        }
        if (toggle.getAttribute('data-grid-toggle-bound') !== '1') {
            toggle.setAttribute('data-grid-toggle-bound', '1');
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (grid.classList.contains('is-open')) {
                    closeFixedSlotTimeGrids();
                } else {
                    openFixedSlotTimeGrid(wrap, timeSelect, grid);
                }
            });
            toggle.addEventListener('keydown', function (e) {
                if (e.key === ' ' || e.key === 'Enter' || e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!grid.classList.contains('is-open')) {
                        openFixedSlotTimeGrid(wrap, timeSelect, grid);
                    }
                }
            });
        }
        if (timeSelect.getAttribute('data-grid-select-bound') !== '1') {
            timeSelect.setAttribute('data-grid-select-bound', '1');
            timeSelect.addEventListener('mousedown', function (e) {
                e.preventDefault();
                if (grid.classList.contains('is-open')) {
                    closeFixedSlotTimeGrids();
                } else {
                    openFixedSlotTimeGrid(wrap, timeSelect, grid);
                }
            });
            timeSelect.addEventListener('keydown', function (e) {
                if (e.key === ' ' || e.key === 'Enter' || e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!grid.classList.contains('is-open')) {
                        openFixedSlotTimeGrid(wrap, timeSelect, grid);
                    }
                }
            });
        }
        syncFixedSlotTimeGrid(wrap, timeSelect.value);
    }
    function fixedSlotFieldsHtml(kind) {
        var isSearch = kind === 'search';
        return '<span class="fixed-slot-fields">' +
            '<input type="date" class="' + (isSearch ? 'search-slot-date' : 'course-slot-date') + '" />' +
            '<span class="fixed-slot-time-wrap"><select class="' + (isSearch ? 'search-slot-time' : 'course-slot-time') + '">' + quarterHourTimeOptionsHtml() + '</select></span>' +
            quarterHourTimeGridHtml() +
            '<input type="hidden" class="' + (isSearch ? 'search-slot-input' : 'course-slot-input') + '" value="" />' +
            '</span>';
    }
    function fillFixedSlotParts(input, datetimeLocal) {
        if (!input) {
            return;
        }
        var wrap = input.closest('.course_slot, .search_slot') || input.parentNode;
        var snapped = snapDatetimeLocalMinutes(datetimeLocal);
        var dateInput = wrap ? wrap.querySelector('.course-slot-date, .search-slot-date') : null;
        var timeSelect = wrap ? wrap.querySelector('.course-slot-time, .search-slot-time') : null;
        var parts = snapped.match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/);
        if (dateInput) {
            dateInput.value = parts ? parts[1] : '';
        }
        if (timeSelect) {
            timeSelect.value = parts ? parts[2] : '';
        }
        syncFixedSlotTimeGrid(wrap, parts ? parts[2] : '');
        input.value = parts ? (parts[1] + 'T' + parts[2]) : '';
    }
    function syncFixedSlotHidden(input) {
        if (!input) {
            return;
        }
        var wrap = input.closest('.course_slot, .search_slot') || input.parentNode;
        var dateInput = wrap ? wrap.querySelector('.course-slot-date, .search-slot-date') : null;
        var timeSelect = wrap ? wrap.querySelector('.course-slot-time, .search-slot-time') : null;
        var day = dateInput ? String(dateInput.value || '').trim() : '';
        var time = timeSelect ? String(timeSelect.value || '').trim() : '';
        input.value = (day && time) ? (day + 'T' + time) : '';
    }
    function bindFixedSlotInput(input) {
        if (!input) {
            return;
        }
        var wrap = input.closest('.course_slot, .search_slot') || input.parentNode;
        if (!wrap) {
            return;
        }
        var isSearch = input.classList.contains('search-slot-input');
        var dateClass = isSearch ? 'search-slot-date' : 'course-slot-date';
        var timeClass = isSearch ? 'search-slot-time' : 'course-slot-time';
        var dateInput = wrap.querySelector('.' + dateClass);
        var timeSelect = wrap.querySelector('.' + timeClass);
        var fields = wrap.querySelector('.fixed-slot-fields');
        if (!fields) {
            fields = document.createElement('span');
            fields.className = 'fixed-slot-fields';
            input.parentNode.insertBefore(fields, input);
        }
        if (input.getAttribute('type') === 'datetime-local' || input.getAttribute('type') === 'text') {
            input.type = 'hidden';
            input.removeAttribute('step');
        }
        if (!dateInput) {
            dateInput = document.createElement('input');
            dateInput.type = 'date';
            dateInput.className = dateClass;
            fields.appendChild(dateInput);
        } else if (dateInput.parentNode !== fields) {
            fields.appendChild(dateInput);
        }
        if (!timeSelect) {
            timeSelect = document.createElement('select');
            timeSelect.className = timeClass;
            timeSelect.innerHTML = quarterHourTimeOptionsHtml();
            fields.appendChild(timeSelect);
        } else {
            var existingTimeWrap = timeSelect.closest('.fixed-slot-time-wrap');
            if (existingTimeWrap) {
                if (existingTimeWrap.parentNode !== fields) {
                    fields.appendChild(existingTimeWrap);
                }
            } else if (timeSelect.parentNode !== fields) {
                fields.appendChild(timeSelect);
            }
        }
        if (input.parentNode !== fields) {
            fields.appendChild(input);
        }
        ensureFixedSlotTimeGrid(wrap, timeSelect);
        if (input.getAttribute('data-slot-bound') !== '1') {
            input.setAttribute('data-slot-bound', '1');
            dateInput.addEventListener('change', function(){
                syncFixedSlotHidden(input);
            });
            timeSelect.addEventListener('change', function(){
                syncFixedSlotHidden(input);
            });
        }
        if (input.value) {
            fillFixedSlotParts(input, input.value);
        } else {
            syncFixedSlotHidden(input);
        }
    }
    function bindAllFixedSlotInputs() {
        document.querySelectorAll('.course-slot-input, .search-slot-input').forEach(bindFixedSlotInput);
    }
    function parseClockMinutes(value) {
        var parts = String(value || '').split(':');
        if (parts.length < 2) {
            return null;
        }
        var hour = parseInt(parts[0], 10);
        var minute = parseInt(parts[1], 10);
        if (isNaN(hour) || isNaN(minute)) {
            return null;
        }
        return hour * 60 + minute;
    }
    function currentScheduleByDay() {
        var map = {};
        document.querySelectorAll('.schedule-day-row').forEach(function(row){
            var cb = row.querySelector('.schedule-day-cb');
            var fromSel = row.querySelector('.schedule-from');
            var toSel = row.querySelector('.schedule-to');
            if (!cb || !cb.checked || !fromSel || !toSel) {
                return;
            }
            var fromMin = parseClockMinutes(fromSel.value);
            var toMin = parseClockMinutes(toSel.value);
            var day = parseInt(cb.getAttribute('data-day') || cb.value, 10);
            if (day >= 1 && day <= 7 && fromMin !== null && toMin !== null && toMin > fromMin) {
                map[day] = [fromMin, toMin];
            }
        });
        return map;
    }
    function describeFixedSlotIssue(localValue, durationMin, schedule, kindLabel) {
        var raw = snapDatetimeLocalMinutes(localValue);
        if (!raw) {
            return 'Для ' + kindLabel + ' с фиксированной датой выберите дату и время.';
        }
        var start = parseLocalDateTime(raw);
        if (!start) {
            return 'Для ' + kindLabel + ' указана некорректная дата и время.';
        }
        if (start.getTime() <= Date.now()) {
            return 'Нельзя сохранить ' + kindLabel + ' на прошедшее время.';
        }
        var days = Object.keys(schedule);
        if (!days.length) {
            return null;
        }
        var duration = Math.max(15, parseInt(durationMin, 10) || 0);
        var end = new Date(start.getTime() + duration * 60000);
        var jsDay = start.getDay();
        var isoDay = jsDay === 0 ? 7 : jsDay;
        var startMin = start.getHours() * 60 + start.getMinutes();
        var endMin = end.getHours() * 60 + end.getMinutes();
        var outside = start.toDateString() !== end.toDateString()
            || !schedule[isoDay]
            || startMin < schedule[isoDay][0]
            || endMin > schedule[isoDay][1];
        if (!outside) {
            return null;
        }
        return 'Выбранные дата и время не входят в расписание. Измените фиксированную дату и время.';
    }
    function findFixedSlotScheduleIssue() {
        var schedule = currentScheduleByDay();
        var issue = null;
        document.querySelectorAll('#jform_courses_servis .service__item').forEach(function(row){
            if (issue) {
                return;
            }
            var mode = row.querySelector('.course-mode-select');
            if (!mode || String(mode.value || 'free') !== 'fixed') {
                return;
            }
            var slot = row.querySelector('.course-slot-input');
            var duration = row.querySelector('.course-duration-select');
            var msg = describeFixedSlotIssue(slot ? slot.value : '', duration ? duration.value : 0, schedule, 'курс');
            if (msg) {
                issue = { message: msg, kind: 'course' };
            }
        });
        if (issue) {
            return issue;
        }
        document.querySelectorAll('#jform_searches_servis .service__item').forEach(function(row){
            if (issue) {
                return;
            }
            var mode = row.querySelector('.search-mode-select');
            if (!mode || String(mode.value || 'free') !== 'fixed') {
                return;
            }
            var slot = row.querySelector('.search-slot-input');
            var duration = row.querySelector('.search-duration-select');
            var msg = describeFixedSlotIssue(slot ? slot.value : '', duration ? duration.value : 0, schedule, 'поиск моделей');
            if (msg) {
                issue = { message: msg, kind: 'search' };
            }
        });
        return issue;
    }
    function showFixedSlotNotice(message, kind) {
        if (kind === 'course') {
            setTab('jsn_courses');
        } else if (kind === 'search') {
            setTab('jsn_searches');
        }
        if (window.ViglingNotify && typeof window.ViglingNotify.warning === 'function') {
            window.ViglingNotify.warning(message, { timeout: 0 });
            return;
        }
        window.alert(message);
    }

    function normalizeDatetimeFromLocal(value) {
        var date = parseLocalDateTime(value);
        if (!date) {
            return '';
        }
        var y = date.getUTCFullYear();
        var m = String(date.getUTCMonth() + 1).padStart(2, '0');
        var d = String(date.getUTCDate()).padStart(2, '0');
        var h = String(date.getUTCHours()).padStart(2, '0');
        var i = String(date.getUTCMinutes()).padStart(2, '0');
        var s = String(date.getUTCSeconds()).padStart(2, '0');
        return y + '-' + m + '-' + d + ' ' + h + ':' + i + ':' + s;
    }

    function syncCourseModeState(row) {
        if (!row || !row.length) {
            return;
        }
        var modeSelect = row.find('.course-mode-select');
        var modeWrap = row.find('.course_mode');
        var slotInput = row.find('.course-slot-input');
        var capacityInput = row.find('.course-capacity-input');
        var concurrentInput = row.find('.course-concurrent-input');
        var mode = String(modeSelect.val() || 'free');
        var capacity = parseInt(String(capacityInput.val() || '0'), 10) || 0;
        modeWrap.toggleClass('is-free', mode !== 'fixed');
        row.toggleClass('is-free-mode', mode !== 'fixed');
        row.toggleClass('has-capacity', capacity >= 1);
        if (mode !== 'fixed') {
            fillFixedSlotParts(slotInput.get(0), '');
        }
        if (concurrentInput.length) {
            var maxConcurrent = Math.max(1, capacity);
            concurrentInput.attr('max', String(maxConcurrent));
            var concurrent = parseInt(String(concurrentInput.val() || '1'), 10) || 1;
            if (concurrent < 1) {
                concurrent = 1;
            }
            if (concurrent > maxConcurrent) {
                concurrent = maxConcurrent;
            }
            concurrentInput.val(String(concurrent));
        }
    }

    function syncCourseMediaState(row) {
        if (!row || !row.length) {
            return;
        }
        var fileInput = row.find('.course-media-file-input');
        var hiddenInput = row.find('.course-media-input');
        var currentNode = row.find('.course-media-current');
        var file = fileInput.length && fileInput[0].files && fileInput[0].files.length ? fileInput[0].files[0] : null;
        if (file && file.name) {
            currentNode.text('Новый файл: ' + file.name);
            updateMediaPreview(row, file, '');
            return;
        }
        var existingPath = String(hiddenInput.val() || '').trim();
        currentNode.text(existingPath ? ('Текущий файл: ' + basenameFromPath(existingPath)) : 'Файл не выбран');
        updateMediaPreview(row, null, existingPath);
    }

    function syncSearchModeState(row) {
        if (!row || !row.length) {
            return;
        }
        var modeSelect = row.find('.search-mode-select');
        var modeWrap = row.find('.search_mode');
        var slotInput = row.find('.search-slot-input');
        var mode = String(modeSelect.val() || 'free');
        modeWrap.toggleClass('is-free', mode !== 'fixed');
        if (mode !== 'fixed') {
            fillFixedSlotParts(slotInput.get(0), '');
        }
    }

    function syncSearchMediaState(row) {
        if (!row || !row.length) {
            return;
        }
        var fileInput = row.find('.search-media-file-input');
        var hiddenInput = row.find('.search-media-input');
        var currentNode = row.find('.search-media-current');
        var file = fileInput.length && fileInput[0].files && fileInput[0].files.length ? fileInput[0].files[0] : null;
        if (file && file.name) {
            currentNode.text('Новый файл: ' + file.name);
            updateMediaPreview(row, file, '');
            return;
        }
        var existingPath = String(hiddenInput.val() || '').trim();
        currentNode.text(existingPath ? ('Текущий файл: ' + basenameFromPath(existingPath)) : 'Файл не выбран');
        updateMediaPreview(row, null, existingPath);
    }

    function addServiceRow(categoryLabel) {
        var catId = parseInt(categoryLabel.data('id'), 10);
        if (!catId) {
            return;
        }

        var row = $('<p class="service__item">' +
            '<select class="service-select">' + serviceOptionsHtml(catId) + '</select>' +
            '<span class="time"><label>Время:</label><select class="time-select">' + durationOptionsHtml() + '</select>&nbsp;мин.</span>' +
            '<span class="time2"><label>Перерыв:</label><select class="pause-select">' + durationOptionsHtml() + '</select>&nbsp;мин.</span>' +
            '<span class="price"><label>Стоимость:</label><input type="number" min="0" step="1" class="price-input" value="" /></span>' +
            '<button type="button" class="btn-remove-service">Удалить</button>' +
        '</p>');

        row.attr('data-category-id', String(catId));
        row.attr('data-course-id', '0');
        categoryLabel.find('.service_list').append(row);
        updateTabsContainerHeight();
        persistDraftState();
    }

    function addCourseRow(categoryLabel) {
        var catId = parseInt(categoryLabel.data('id'), 10);
        if (!catId) {
            return;
        }

        var row = $('<p class="service__item">' +
            '<span class="course_title"><label>Название курса:</label><input type="text" maxlength="150" class="course-title-input" value="" /></span>' +
            '<span class="course_desc"><label>Описание:</label><textarea maxlength="150" placeholder="До 150 символов" class="course-description-input"></textarea></span>' +
            '<span class="course_media"><label>Изображение:</label><span class="course-media-field"><input type="hidden" class="course-media-input" value="" /><input type="file" name="jform[upload_course_media][]" accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.heif,image/jpeg,image/png,image/webp,image/gif" class="course-media-file-input" data-vigling-manual="1" /><span class="media-preview-thumb" hidden><img alt=""><button type="button" class="lk-portfolio-remove media-preview-remove" title="Удалить">×</button></span><span class="course-media-current">Файл не выбран</span></span></span>' +
            '<span class="course_price"><label>Стоимость:</label><input type="number" min="0" step="1" class="course-price-input" value="" /></span>' +
            '<span class="course_duration"><label>Длительность:</label><select class="course-duration-select">' + durationOptionsHtml() + '</select>&nbsp;мин.</span>' +
            '<span class="course_mode"><label>Режим записи:</label><select class="course-mode-select"><option value="free">Любое время</option><option value="fixed">Фиксированная дата</option></select><span class="course_slot"><label>Дата и время:</label>' + fixedSlotFieldsHtml('course') + '</span></span>' +
            '<span class="course_capacity"><label>Лимит мест:</label><input type="number" min="1" step="1" class="course-capacity-input" value="1" /></span>' +
            '<span class="course_concurrent"><label>Одновременно участников:</label><input type="number" min="1" step="1" class="course-concurrent-input" value="1" /></span>' +
            '<button type="button" class="btn-remove-service">Удалить</button>' +
        '</p>');

        row.attr('data-category-id', String(catId));
        categoryLabel.find('.service_list').append(row);
        syncCourseModeState(row);
        syncCourseMediaState(row);
        bindFixedSlotInput(row.find('.course-slot-input').get(0));
        updateTabsContainerHeight();
        persistDraftState();
    }

    function addSearchRow(categoryLabel) {
        var catId = parseInt(categoryLabel.data('id'), 10);
        if (!catId) {
            return;
        }

        var row = $('<p class="service__item">' +
            '<span class="search_title"><label>Название поиска:</label><input type="text" maxlength="150" class="search-title-input" value="" /></span>' +
            '<span class="search_desc"><label>Описание:</label><textarea maxlength="150" placeholder="До 150 символов" class="search-description-input"></textarea></span>' +
            '<span class="search_media"><label>Изображение:</label><span class="search-media-field"><input type="hidden" class="search-media-input" value="" /><input type="file" name="jform[upload_search_media][]" accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.heif,image/jpeg,image/png,image/webp,image/gif" class="search-media-file-input" data-vigling-manual="1" /><span class="media-preview-thumb" hidden><img alt=""><button type="button" class="lk-portfolio-remove media-preview-remove" title="Удалить">×</button></span><span class="search-media-current">Файл не выбран</span></span></span>' +
            '<span class="search_price"><label>Стоимость:</label><input type="number" min="0" step="1" class="search-price-input" value="" /></span>' +
            '<span class="search_duration"><label>Длительность:</label><select class="search-duration-select">' + durationOptionsHtml() + '</select>&nbsp;мин.</span>' +
            '<span class="search_mode"><label>Режим записи:</label><select class="search-mode-select"><option value="free">Любое время</option><option value="fixed">Фиксированная дата</option></select><span class="search_slot"><label>Дата и время:</label>' + fixedSlotFieldsHtml('search') + '</span></span>' +
            '<span class="search_capacity"><label>Лимит мест:</label><input type="number" min="1" step="1" class="search-capacity-input" value="1" /></span>' +
            '<button type="button" class="btn-remove-service">Удалить</button>' +
        '</p>');

        row.attr('data-category-id', String(catId));
        categoryLabel.find('.service_list').append(row);
        syncSearchModeState(row);
        syncSearchMediaState(row);
        bindFixedSlotInput(row.find('.search-slot-input').get(0));
        updateTabsContainerHeight();
        persistDraftState();
    }

    function serializeServiceRows() {
        var items = [];
        $('#jform_vyberite_usl .service__item').each(function () {
            var row = $(this);
            items.push({
                id: parseInt(row.attr('data-course-id') || '0', 10) || 0,
                categoryId: parseInt(row.attr('data-category-id') || '0', 10) || 0,
                serviceRaw: String(row.find('.service-select').val() || ''),
                duration: String(row.find('.time-select').val() || ''),
                pause: String(row.find('.pause-select').val() || ''),
                price: String(row.find('.price-input').val() || '')
            });
        });
        return items;
    }

    function serializeCourseRows() {
        var items = [];
        $('#jform_courses_servis .service__item').each(function () {
            var row = $(this);
            items.push({
                categoryId: parseInt(row.attr('data-category-id') || '0', 10) || 0,
                title: String(row.find('.course-title-input').val() || ''),
                description: String(row.find('.course-description-input').val() || ''),
                mediaPath: String(row.find('.course-media-input').val() || ''),
                price: parseInt(row.find('.course-price-input').val() || '0', 10) || 0,
                duration: parseInt(row.find('.course-duration-select').val() || '0', 10) || 0,
                capacity: parseInt(row.find('.course-capacity-input').val() || '1', 10) || 1,
                concurrentParticipants: parseInt(row.find('.course-concurrent-input').val() || '1', 10) || 1,
                bookingMode: String(row.find('.course-mode-select').val() || 'free'),
                slotStartLocal: String(row.find('.course-slot-input').val() || ''),
                slotStartUtc: normalizeDatetimeFromLocal(String(row.find('.course-slot-input').val() || ''))
            });
        });
        return items;
    }

    function serializeSearchRows() {
        var items = [];
        $('#jform_searches_servis .service__item').each(function () {
            var row = $(this);
            items.push({
                categoryId: parseInt(row.attr('data-category-id') || '0', 10) || 0,
                title: String(row.find('.search-title-input').val() || ''),
                description: String(row.find('.search-description-input').val() || ''),
                mediaPath: String(row.find('.search-media-input').val() || ''),
                price: parseInt(row.find('.search-price-input').val() || '0', 10) || 0,
                duration: parseInt(row.find('.search-duration-select').val() || '0', 10) || 0,
                capacity: parseInt(row.find('.search-capacity-input').val() || '1', 10) || 1,
                bookingMode: String(row.find('.search-mode-select').val() || 'free'),
                slotStartLocal: String(row.find('.search-slot-input').val() || ''),
                slotStartUtc: normalizeDatetimeFromLocal(String(row.find('.search-slot-input').val() || ''))
            });
        });
        return items;
    }

    function buildCoursePayload() {
        return {
            version: 1,
            items: serializeCourseRows()
                .filter(function (row) {
                    return row.categoryId && String(row.title || '').trim() && row.price > 0 && row.duration > 0;
                })
                .map(function (row) {
                    var slotStartUtc = String(row.slotStartUtc || '').trim();
                    var capacity = Math.max(1, parseInt(row.capacity || 1, 10) || 1);
                    var concurrent = Math.max(1, parseInt(row.concurrentParticipants || 1, 10) || 1);
                    if (concurrent > capacity) {
                        concurrent = capacity;
                    }
                    var bookingMode = String(row.bookingMode || 'free') === 'fixed' ? 'fixed' : 'free';
                    var slotLocal = String(row.slotStartLocal || '').trim();
                    var slotUtc = slotStartUtc;
                    var part = {
                        duration_min: row.duration,
                        capacity: capacity,
                        slot_start_utc: bookingMode === 'fixed' && slotUtc !== '' ? slotUtc : '',
                        slot_start_local: bookingMode === 'fixed' ? slotLocal : ''
                    };
                    return {
                        id: parseInt(row.id || 0, 10) || 0,
                        category_id: row.categoryId,
                        title: String(row.title || '').trim(),
                        description: String(row.description || '').trim(),
                        media_path: String(row.mediaPath || '').trim(),
                        price: row.price,
                        duration_min: row.duration,
                        capacity: capacity,
                        concurrent_participants: concurrent,
                        booking_mode: bookingMode,
                        slot_start_utc: part.slot_start_utc,
                        slot_start_local: part.slot_start_local,
                        lessons_count: 1,
                        parts: [part]
                    };
                })
        };
    }

    function buildSearchPayload() {
        return {
            version: 1,
            items: serializeSearchRows()
                .filter(function (row) {
                    return row.categoryId && String(row.title || '').trim() && row.price > 0 && row.duration > 0;
                })
                .map(function (row) {
                    var slotStartUtc = String(row.slotStartUtc || '').trim();
                    return {
                        id: parseInt(row.id || 0, 10) || 0,
                        category_id: row.categoryId,
                        title: String(row.title || '').trim(),
                        description: String(row.description || '').trim(),
                        media_path: String(row.mediaPath || '').trim(),
                        price: row.price,
                        duration_min: row.duration,
                        capacity: Math.max(1, parseInt(row.capacity || 1, 10) || 1),
                        booking_mode: String(row.bookingMode || 'free') === 'fixed' ? 'fixed' : 'free',
                        slot_start_utc: String(row.bookingMode || 'free') === 'fixed' && slotStartUtc !== ''
                            ? slotStartUtc
                            : '',
                        slot_start_local: String(row.bookingMode || 'free') === 'fixed'
                            ? String(row.slotStartLocal || '').trim()
                            : ''
                    };
                })
        };
    }

    function courseRowPayloadEligible(row) {
        var $row = $(row);
        var catId = parseInt($row.attr('data-category-id') || '0', 10) || 0;
        var title = String($row.find('.course-title-input').val() || '').trim();
        var price = parseInt($row.find('.course-price-input').val() || '0', 10) || 0;
        var duration = parseInt($row.find('.course-duration-select').val() || '0', 10) || 0;
        return catId > 0 && title !== '' && price > 0 && duration > 0;
    }
    function syncCourseMediaUploadInputs() {
        $('#jform_courses_servis .service__item').each(function () {
            var eligible = courseRowPayloadEligible(this);
            $(this).find('.course-media-file-input').prop('disabled', !eligible);
        });
    }
    function syncCourseSlotHiddenValues() {
        $('#jform_courses_servis .course-slot-input').each(function () {
            syncFixedSlotHidden(this);
        });
    }
    function syncCoursePayloadInput() {
        syncCourseSlotHiddenValues();
        syncCourseMediaUploadInputs();
        $('#jform_vigling_courses_payload').val(JSON.stringify(buildCoursePayload()));
    }

    function syncSearchPayloadInput() {
        $('#jform_vigling_searches_payload').val(JSON.stringify(buildSearchPayload()));
    }

    function applyServiceRows(items) {
        if (!Array.isArray(items) || !items.length) {
            return;
        }
        items.forEach(function (item) {
            var catId = parseInt(item.categoryId || 0, 10);
            if (!catId) {
                return;
            }
            var label = $('#jform_vyberite_usl > label[data-id="' + catId + '"]');
            if (!label.length) {
                return;
            }
            addServiceRow(label);
            var row = label.find('.service__item').last();
            if (!row.length) {
                return;
            }
            row.find('.service-select').val(String(item.serviceRaw || ''));
            row.find('.time-select').val(String(item.duration || '15'));
            row.find('.pause-select').val(String(item.pause || '15'));
            row.find('.price-input').val(String(item.price || ''));
        });
        updateTabsContainerHeight();
    }

    function applyCourseRows(items) {
        if (!Array.isArray(items) || !items.length) {
            return;
        }
        items.forEach(function (item) {
            var catId = parseInt(item.categoryId || 0, 10);
            if (!catId) {
                return;
            }
            var label = $('#jform_courses_servis > label[data-id="' + catId + '"]');
            if (!label.length) {
                return;
            }
            addCourseRow(label);
            var row = label.find('.service__item').last();
            if (!row.length) {
                return;
            }
            row.attr('data-course-id', String(parseInt(item.id || 0, 10) || 0));
            row.find('.course-title-input').val(String(item.title || ''));
            row.find('.course-description-input').val(String(item.description || ''));
            row.find('.course-media-input').val(String(item.mediaPath || ''));
            row.find('.course-price-input').val(String(parseInt(item.price || '0', 10) || 0));
            row.find('.course-duration-select').val(String(parseInt(item.duration || '0', 10) || 0));
            row.find('.course-capacity-input').val(String(Math.max(1, parseInt(item.capacity || '1', 10) || 1)));
            row.find('.course-concurrent-input').val(String(Math.max(1, parseInt(item.concurrentParticipants || '1', 10) || 1)));
            row.find('.course-mode-select').val(String(item.bookingMode || 'free'));
            row.find('.course-slot-input').val(formatDatetimeLocal(String(item.slotStartUtc || '')));
            bindFixedSlotInput(row.find('.course-slot-input').get(0));
            syncCourseModeState(row);
            syncCourseMediaState(row);
        });
        updateTabsContainerHeight();
    }

    function applySearchRows(items) {
        if (!Array.isArray(items) || !items.length) {
            return;
        }
        items.forEach(function (item) {
            var catId = parseInt(item.categoryId || 0, 10);
            if (!catId) {
                return;
            }
            var label = $('#jform_searches_servis > label[data-id="' + catId + '"]');
            if (!label.length) {
                return;
            }
            addSearchRow(label);
            var row = label.find('.service__item').last();
            if (!row.length) {
                return;
            }
            row.attr('data-search-id', String(parseInt(item.id || 0, 10) || 0));
            row.find('.search-title-input').val(String(item.title || ''));
            row.find('.search-description-input').val(String(item.description || ''));
            row.find('.search-media-input').val(String(item.mediaPath || ''));
            row.find('.search-price-input').val(String(parseInt(item.price || '0', 10) || 0));
            row.find('.search-duration-select').val(String(parseInt(item.duration || '0', 10) || 0));
            row.find('.search-capacity-input').val(String(Math.max(1, parseInt(item.capacity || '1', 10) || 1)));
            row.find('.search-mode-select').val(String(item.bookingMode || 'free'));
            row.find('.search-slot-input').val(formatDatetimeLocal(String(item.slotStartUtc || '')));
            bindFixedSlotInput(row.find('.search-slot-input').get(0));
            syncSearchModeState(row);
            syncSearchMediaState(row);
        });
        updateTabsContainerHeight();
    }

    function collectDraftState() {
        var selectedSpecs = [];
        $('#jform_vyberite_spetsialnos input[type="checkbox"]:checked').each(function () {
            selectedSpecs.push(parseInt(this.value, 10));
        });

        var selectedDays = [];
        var workFromByDay = {};
        var workToByDay = {};
        $('#jform_work_day .schedule-day-row').each(function () {
            var row = $(this);
            var cb = row.find('.schedule-day-cb');
            var day = parseInt(cb.val(), 10);
            if (isNaN(day)) {
                return;
            }
            workFromByDay[day] = String(row.find('.schedule-from').val() || '');
            workToByDay[day] = String(row.find('.schedule-to').val() || '');
            if (cb.prop('checked')) {
                selectedDays.push(day);
            }
        });

        return {
            registrationType: currentType,
            locked: typeSelectionLocked,
            activeTab: currentTab,
            fields: {
                name: $('#jform_name').val() || '',
                lastname: $('#jform_lastname').val() || '',
                phone: $('#jform_telefon').val() || '',
                email: $('#jform_email1').val() || '',
                city: $('#jform_sity').val() || '',
                region: $('#jform_area').val() || '',
                address1: $('#jform_street').val() || '',
                address2: $('#jform_house_number').val() || '',
                doorway: $('#jform_doorway').val() || '',
                floor: $('#jform_floor').val() || '',
                apartment: $('#jform_apartment').val() || '',
                home: $('#jform_home input:checked').map(function () { return $(this).val(); }).get(),
                payment: $('#jform_payment_method input:checked').map(function () { return $(this).val(); }).get(),
                children: $('#jform_suitable_for_children').prop('checked') === true,
                website: $('#jform_link').val() || '',
                telegram: $('#jform_telegram').val() || '',
                max: $('#jform_max').val() || '',
                aboutme: $('#jform_o_sebe').val() || '',
                workFrom: $('#jform_work_from').val() || '',
                workTo: $('#jform_work_to').val() || '',
                workFromByDay: workFromByDay,
                workToByDay: workToByDay
            },
            passwordFields: {
                password1: $('#jform_password1').val() || '',
                password2: $('#jform_password2').val() || ''
            },
            privacyConsent: $('#privacy_consent').prop('checked') === true,
            specialties: selectedSpecs,
            workDays: selectedDays,
            services: serializeServiceRows(),
            courses: serializeCourseRows(),
            searches: serializeSearchRows()
        };
    }

    function persistDraftState() {
        syncCoursePayloadInput();
        syncSearchPayloadInput();
        try {
            window.sessionStorage.setItem(storageKey, JSON.stringify(collectDraftState()));
        } catch (e) {
            // ignore storage errors
        }
    }

    function clearDraftState() {
        storageKeys.forEach(function (key) {
            try {
                window.sessionStorage.removeItem(key);
            } catch (e) {
                // ignore storage errors
            }
            try {
                window.localStorage.removeItem(key);
            } catch (e) {
                // ignore storage errors
            }
        });
    }

    function getNavigationType() {
        try {
            if (window.performance && typeof window.performance.getEntriesByType === 'function') {
                var entries = window.performance.getEntriesByType('navigation');
                if (entries && entries.length && entries[0] && entries[0].type) {
                    return String(entries[0].type);
                }
            }
            if (window.performance && window.performance.navigation) {
                var nav = window.performance.navigation.type;
                if (nav === 1) {
                    return 'reload';
                }
                if (nav === 2) {
                    return 'back_forward';
                }
                return 'navigate';
            }
        } catch (e) {
            // ignore unsupported performance API
        }
        return 'navigate';
    }

    function shouldRestoreDraftStateOnLoad() {
        return getNavigationType() === 'reload';
    }

    function restoreDraftState() {
        var raw = '';
        try {
            raw = window.sessionStorage.getItem(storageKey) || '';
        } catch (e) {
            raw = '';
        }
        if (!raw) {
            return false;
        }
        var draft = safeParseJson(raw, null);
        if (!draft || typeof draft !== 'object') {
            return false;
        }

        var restoredType = String(draft.registrationType || 'client');
        if (!tabsByType[restoredType]) {
            restoredType = 'client';
        }
        currentType = restoredType;
        typeInput.val(restoredType);
        isMasterInput.val(masterValueByType[restoredType] || '0');
        setType(restoredType);

        var fields = draft.fields || {};
        $('#jform_name').val(fields.name || '');
        $('#jform_lastname').val(fields.lastname || '');
        $('#jform_telefon').val(fields.phone || '');
        if (window.ViglingPhoneMask && phoneInput[0]) {
            window.ViglingPhoneMask.sync(phoneInput[0]);
        }
        $('#jform_email1').val(fields.email || '');
        $('#jform_sity').val(fields.city || '');
        $('#jform_area').val(fields.region || '');
        $('#jform_street').val(fields.address1 || '');
        $('#jform_house_number').val(fields.address2 || '');
        $('#jform_doorway').val(fields.doorway || '');
        $('#jform_floor').val(fields.floor || '');
        $('#jform_apartment').val(fields.apartment || '');
        var homeVals = Array.isArray(fields.home) ? fields.home.map(String) : [];
        $('#jform_home input[type="checkbox"]').each(function () {
            var on = homeVals.indexOf(String($(this).val())) !== -1;
            $(this).prop('checked', on);
            $(this).closest('label').toggleClass('active', on);
        });
        var payVals = Array.isArray(fields.payment) ? fields.payment.map(String) : [];
        $('#jform_payment_method input[type="checkbox"]').each(function () {
            var on = payVals.indexOf(String($(this).val())) !== -1;
            $(this).prop('checked', on);
            $(this).closest('label').toggleClass('active', on);
        });
        $('#jform_suitable_for_children').prop('checked', !!fields.children).closest('label').toggleClass('active', !!fields.children);
        $('#jform_link').val(fields.website || '');
        $('#jform_telegram').val(fields.telegram || '');
        $('#jform_max').val(fields.max || '');
        $('#jform_o_sebe').val(fields.aboutme || '');
        $('#jform_work_from').val(fields.workFrom || '');
        $('#jform_work_to').val(fields.workTo || '');
        var fromByDay = fields.workFromByDay || {};
        var toByDay = fields.workToByDay || {};
        $('#jform_work_day .schedule-day-row').each(function () {
            var row = $(this);
            var day = String(row.find('.schedule-day-cb').val() || '');
            if (fromByDay[day] || fromByDay[parseInt(day, 10)]) {
                row.find('.schedule-from').val(fromByDay[day] || fromByDay[parseInt(day, 10)] || '');
            }
            if (toByDay[day] || toByDay[parseInt(day, 10)]) {
                row.find('.schedule-to').val(toByDay[day] || toByDay[parseInt(day, 10)] || '');
            }
        });

        var passwordFields = draft.passwordFields || {};
        $('#jform_password1').val(passwordFields.password1 || '');
        $('#jform_password2').val(passwordFields.password2 || '');
        $('#privacy_consent').prop('checked', draft.privacyConsent === true);

        $('#jform_vyberite_spetsialnos input[type="checkbox"]').prop('checked', false);
        if (Array.isArray(draft.specialties)) {
            draft.specialties.forEach(function (id) {
                $('#jform_vyberite_spetsialnos input[type="checkbox"][value="' + parseInt(id, 10) + '"]').prop('checked', true);
            });
        }
        syncSpecialtyActiveState();
        renderServiceBuilders();
        renderCourseBuilders();
        renderSearchBuilders();
        applyServiceRows(draft.services || []);
        applyCourseRows(draft.courses || []);
        applySearchRows(draft.searches || []);

        $('#jform_work_day input[type="checkbox"]').prop('checked', false);
        if (Array.isArray(draft.workDays) && draft.workDays.length) {
            draft.workDays.forEach(function (id) {
                $('#jform_work_day input[type="checkbox"][value="' + parseInt(id, 10) + '"]').prop('checked', true);
            });
        }
        syncRegistrationScheduleRows();

        if (draft.locked) {
            lockTypeSelection();
            var allowed = tabsForCurrentType();
            var tabToOpen = String(draft.activeTab || allowed[0]);
            if (allowed.indexOf(tabToOpen) === -1) {
                tabToOpen = allowed[0];
            }
            setTab(tabToOpen);
        }

        syncUsernameWithEmail();
        updateTabsContainerHeight();
        return true;
    }

    function buildLegacyPricesFromRows(rows) {
        var grouped = {};
        rows.each(function () {
            var row = $(this);
            var catId = String(row.data('category-id') || '');
            var serviceRaw = String(row.find('.service-select').val() || '');
            var duration = parseInt(row.find('.time-select').val() || '0', 10);
            var pause = parseInt(row.find('.pause-select').val() || '0', 10);
            var price = parseInt(row.find('.price-input').val() || '0', 10);

            if (!catId || !serviceRaw || !price || !duration) {
                return;
            }

            if (!grouped[catId]) {
                grouped[catId] = [];
            }

            grouped[catId].push([price, duration + '.' + pause, serviceRaw]);
        });
        return grouped;
    }

    function buildViglingPayload(rows) {
        var items = [];
        rows.each(function () {
            var row = $(this);
            var catId = String(row.data('category-id') || '');
            var serviceRaw = String(row.find('.service-select').val() || '');
            var duration = parseInt(row.find('.time-select').val() || '0', 10);
            var pause = parseInt(row.find('.pause-select').val() || '0', 10);
            var price = parseInt(row.find('.price-input').val() || '0', 10);

            if (!catId || !serviceRaw || !price || !duration) {
                return;
            }

            items.push({
                cat_id: catId,
                service_raw: serviceRaw,
                price: price,
                duration: String(duration + '.' + pause)
            });
        });

        return {version: 1, items: items};
    }

    function syncUsernameWithEmail() {
        var email = String(emailInput.val() || '').trim();
        usernameInput.val(email);
    }

    function syncRegistrationScheduleRows() {
        var from = [];
        var to = [];
        $('#jform_work_day .schedule-day-row').each(function () {
            var row = $(this);
            var cb = row.find('.schedule-day-cb');
            var fromSel = row.find('.schedule-from');
            var toSel = row.find('.schedule-to');
            var checked = cb.prop('checked') === true;
            row.toggleClass('is-active', checked);
            fromSel.prop('disabled', !checked);
            toSel.prop('disabled', !checked);
            if (checked && fromSel.val() && toSel.val() && String(fromSel.val()) < String(toSel.val())) {
                from.push(String(fromSel.val()));
                to.push(String(toSel.val()));
            }
        });
        $('#jform_work_from').val(from.length ? JSON.stringify(from) : '');
        $('#jform_work_to').val(to.length ? JSON.stringify(to) : '');
    }

    function validateSchedule() {
        if (currentType === 'client') {
            return true;
        }

        var ok = true;
        var hasAny = false;
        $('#jform_work_day .schedule-day-row').each(function () {
            var row = $(this);
            var cb = row.find('.schedule-day-cb');
            if (!cb.prop('checked')) {
                return;
            }
            hasAny = true;
            var from = String(row.find('.schedule-from').val() || '').trim();
            var to = String(row.find('.schedule-to').val() || '').trim();
            if (!from || !to) {
                ok = false;
                return false;
            }
            if (from >= to) {
                ok = false;
                return false;
            }
        });
        if (!hasAny) {
            return true;
        }
        if (!ok) {
            alert('Для каждого выбранного рабочего дня укажите время «с» и «до», и время окончания должно быть позже начала.');
            return false;
        }
        syncRegistrationScheduleRows();
        return true;
    }

    function isPrivacyConsentChecked() {
        return $('#privacy_consent').prop('checked') === true;
    }

    function hidePrivacyConsentError() {
        var errorEl = $('#privacy-consent-error');
        errorEl.removeClass('is-visible').attr('hidden', true).empty();
        $('#privacy_consent').removeAttr('aria-invalid');
    }

    function showPrivacyConsentError() {
        var errorEl = $('#privacy-consent-error');
        var message = 'Для завершения регистрации необходимо принять условия Политики конфиденциальности';
        errorEl
            .text(message)
            .addClass('is-visible')
            .removeAttr('hidden')
            .attr('aria-hidden', 'false');
        $('#privacy_consent').attr('aria-invalid', 'true');
        if (errorEl[0] && typeof errorEl[0].scrollIntoView === 'function') {
            errorEl[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function syncPrivacyConsentError() {
        var allowed = tabsForCurrentType();
        var isFinalStep = allowed.indexOf(currentTab) === allowed.length - 1;
        if (isPrivacyConsentChecked() || !isFinalStep) {
            hidePrivacyConsentError();
        }
    }

    function validatePrivacyConsent() {
        if (isPrivacyConsentChecked()) {
            hidePrivacyConsentError();
            return true;
        }
        showPrivacyConsentError();
        return false;
    }

    if (avatarInput.length && avatarImage.length) {
        avatarInput.on('change', function (e) {
            var input = e.target;
            var applyPreview = function () {
                var file = input.files && input.files[0] ? input.files[0] : null;
                if (!file) {
                    return;
                }
                var src = URL.createObjectURL(file);
                avatarImage.one('load', function () {
                    URL.revokeObjectURL(src);
                });
                avatarImage.attr('src', src);
            };
            if (window.ViglingImageUpload && typeof window.ViglingImageUpload.prepareInput === 'function') {
                window.ViglingImageUpload.prepareInput(input).then(applyPreview);
                return;
            }
            applyPreview();
        });
    }

    function fileKey(file) {
        return [file.name, file.size, file.lastModified].join('::');
    }

    function syncPortfolioInputWithSelectedFiles() {
        if (!portfolioInput.length) {
            return;
        }
        if (!window.DataTransfer) {
            return;
        }
        var dt = new DataTransfer();
        selectedPortfolioFiles.forEach(function (file) {
            dt.items.add(file);
        });
        portfolioInput[0].files = dt.files;
    }

    function renderPortfolioPreview() {
        portfolioGroup.find('.controls.preview.upload-preview').remove();
        if (!selectedPortfolioFiles.length) {
            updateTabsContainerHeight();
            return;
        }
        var anchorControl = portfolioGroup.find('.controls').first();
        selectedPortfolioFiles.forEach(function (file, index) {
            var src = URL.createObjectURL(file);
            var preview = $('<div class="controls preview upload-preview"></div>');
            preview.css('background-image', 'url("' + src + '")');
            preview.append('<img src="' + src + '" alt="" />');
            preview.append('<button type="button" class="lk-portfolio-remove" data-index="' + index + '" title="Удалить">×</button>');
            preview.insertBefore(anchorControl);
        });
        updateTabsContainerHeight();
    }

    if (portfolioInput.length && portfolioGroup.length) {
        portfolioInput.attr('multiple', 'multiple');
        portfolioInput.on('change', function (e) {
            var input = e.target;
            var incoming = input.files ? Array.from(input.files) : [];
            if (!incoming.length) {
                return;
            }
            var existing = {};
            selectedPortfolioFiles.forEach(function (file) {
                existing[fileKey(file)] = true;
            });
            var prepare = window.ViglingImageUpload && typeof window.ViglingImageUpload.prepareFile === 'function'
                ? function (file) { return window.ViglingImageUpload.prepareFile(file); }
                : function (file) { return Promise.resolve({ ok: true, file: file }); };
            var chain = Promise.resolve();
            var startedCount = selectedPortfolioFiles.length;
            incoming.forEach(function (file) {
                chain = chain.then(function () {
                    if (selectedPortfolioFiles.length >= MAX_PORTFOLIO_FILES) {
                        return;
                    }
                    return prepare(file).then(function (result) {
                        if (!result || !result.ok) {
                            if (result && result.error) {
                                alert(result.error);
                            }
                            return;
                        }
                        file = result.file;
                        var key = fileKey(file);
                        if (existing[key]) {
                            return;
                        }
                        if (selectedPortfolioFiles.length >= MAX_PORTFOLIO_FILES) {
                            return;
                        }
                        existing[key] = true;
                        selectedPortfolioFiles.push(file);
                    });
                });
            });
            chain.then(function () {
                if (startedCount >= MAX_PORTFOLIO_FILES || (selectedPortfolioFiles.length >= MAX_PORTFOLIO_FILES && selectedPortfolioFiles.length === startedCount)) {
                    if (startedCount >= MAX_PORTFOLIO_FILES) {
                        alert('Можно загрузить не более 10 фотографий в портфолио.');
                    }
                }
                renderPortfolioPreview();
                syncPortfolioInputWithSelectedFiles();
            });
        });
        portfolioGroup.on('click', '.upload-preview .lk-portfolio-remove', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var index = parseInt($(this).attr('data-index') || '-1', 10);
            if (index < 0) {
                return;
            }
            selectedPortfolioFiles.splice(index, 1);
            renderPortfolioPreview();
            syncPortfolioInputWithSelectedFiles();
        });
    }

    $('#jform_courses_servis, #jform_searches_servis').on('click', '.media-preview-remove', function (e) {
        e.preventDefault();
        e.stopPropagation();
        clearMediaSelection($(this).closest('.service__item'));
        persistDraftState();
    });

    emailInput.on('input change', syncUsernameWithEmail);
    form.on('input change', 'input, select, textarea', persistDraftState);
    form.on('change', '.course-slot-input, .search-slot-input, .course-slot-date, .search-slot-date, .course-slot-time, .search-slot-time', function () {
        var wrap = this.closest ? this.closest('.course_slot, .search_slot') : null;
        var hidden = wrap ? wrap.querySelector('.course-slot-input, .search-slot-input') : this;
        bindFixedSlotInput(hidden);
        persistDraftState();
    });

    tabsNav.on('click', 'li a', function (e) {
        e.preventDefault();
        var tabId = $(this).closest('li').data('tab');
        setTab(String(tabId));
    });

    typeButtons.on('click', function () {
        if (typeSelectionLocked) {
            return;
        }
        setType(String($(this).data('type') || 'client'));
        lockTypeSelection();
    });

    $('#reg-prev-step').on('click', function () {
        var allowed = tabsForCurrentType();
        var idx = allowed.indexOf(currentTab);
        if (idx > 0) {
            setTab(allowed[idx - 1]);
        }
    });

    $('#reg-next-step').on('click', function () {
        var allowed = tabsForCurrentType();
        var idx = allowed.indexOf(currentTab);
        if (idx >= 0 && idx < allowed.length - 1) {
            setTab(allowed[idx + 1]);
        }
    });

    $(document).on('click', '#reg-cancel', function () {
        clearDraftState();
    });

    $('#jform_vyberite_spetsialnos').on('change', 'input[type="checkbox"]', function () {
        $(this).closest('label').toggleClass('active', $(this).prop('checked'));
        renderServiceBuilders();
        renderCourseBuilders();
        renderSearchBuilders();
    });

    $('#jform_vyberite_usl').on('click', '.btn-add-service', function () {
        addServiceRow($(this).closest('label'));
    });

    $('#jform_vyberite_usl').on('click', '.btn-remove-service', function () {
        $(this).closest('.service__item').remove();
        updateTabsContainerHeight();
        persistDraftState();
    });

    $('#jform_courses_servis').on('click', '.stock_key', function () {
        addCourseRow($(this).closest('label'));
    });

    $('#jform_courses_servis').on('click', '.btn-remove-service', function () {
        $(this).closest('.service__item').remove();
        updateTabsContainerHeight();
        persistDraftState();
    });

    $('#jform_courses_servis').on('change', '.course-mode-select', function () {
        var row = $(this).closest('.service__item');
        syncCourseModeState(row);
        persistDraftState();
    });

    $('#jform_courses_servis').on('input change', '.course-capacity-input, .course-concurrent-input', function () {
        var row = $(this).closest('.service__item');
        syncCourseModeState(row);
        persistDraftState();
    });

    $('#jform_courses_servis').on('change', '.course-media-file-input', function () {
        var input = this;
        var row = $(this).closest('.service__item');
        var run = function () { syncCourseMediaState(row); };
        if (window.ViglingImageUpload) {
            window.ViglingImageUpload.prepareInput(input).then(run);
            return;
        }
        run();
    });

    $('#jform_searches_servis').on('click', '.stock_key', function () {
        addSearchRow($(this).closest('label'));
    });

    $('#jform_searches_servis').on('click', '.btn-remove-service', function () {
        $(this).closest('.service__item').remove();
        updateTabsContainerHeight();
        persistDraftState();
    });

    $('#jform_searches_servis').on('change', '.search-mode-select', function () {
        var row = $(this).closest('.service__item');
        syncSearchModeState(row);
        persistDraftState();
    });

    $('#jform_searches_servis').on('change', '.search-media-file-input', function () {
        var input = this;
        var row = $(this).closest('.service__item');
        var run = function () { syncSearchMediaState(row); };
        if (window.ViglingImageUpload) {
            window.ViglingImageUpload.prepareInput(input).then(run);
            return;
        }
        run();
    });

    $('#jsn_login').on('click', '.password-toggle-btn', function () {
        var btn = $(this);
        var input = $(btn.data('target'));
        if (!input.length) {
            return;
        }
        var nextType = input.attr('type') === 'password' ? 'text' : 'password';
        var isText = nextType === 'text';
        input.attr('type', nextType);
        btn.toggleClass('is-active', isText);
        btn.attr('title', isText ? 'Скрыть пароль' : 'Показать пароль');
        btn.attr('aria-label', isText ? 'Скрыть пароль' : 'Показать пароль');
    });

    $('#jsn_login').on('click', '.privacy-consent-label a.z-link', function (e) {
        e.stopPropagation();
    });

    $('#privacy_consent').on('change', function () {
        persistDraftState();
        if (isPrivacyConsentChecked()) {
            hidePrivacyConsentError();
        }
        updateTabsContainerHeight();
    });

    $('#reg-submit').on('click', function (e) {
        bindAllFixedSlotInputs();
        var slotIssue = findFixedSlotScheduleIssue();
        if (slotIssue) {
            e.preventDefault();
            showFixedSlotNotice(slotIssue.message, slotIssue.kind);
            persistDraftState();
            return false;
        }
        if (!isFinalRegistrationStep() || !validatePrivacyConsent()) {
            e.preventDefault();
            return false;
        }
        return true;
    });

    form.on('submit', function (e) {
        if (!isFinalRegistrationStep() || !validatePrivacyConsent()) {
            e.preventDefault();
            recaptchaSubmitBypass = false;
            return false;
        }

        if (recaptchaSubmitBypass) {
            recaptchaSubmitBypass = false;
            syncUsernameWithEmail();
            syncCoursePayloadInput();
            syncSearchPayloadInput();
            return true;
        }

        syncUsernameWithEmail();
        syncCoursePayloadInput();
        syncSearchPayloadInput();
        $('#jform_work_day .schedule-from, #jform_work_day .schedule-to').prop('disabled', false);

        if (!validateSchedule()) {
            e.preventDefault();
            return false;
        }

        bindAllFixedSlotInputs();
        var slotIssue = findFixedSlotScheduleIssue();
        if (slotIssue) {
            e.preventDefault();
            recaptchaSubmitBypass = false;
            showFixedSlotNotice(slotIssue.message, slotIssue.kind);
            persistDraftState();
            return false;
        }

        if (currentType !== 'client' && selectedSpecialtyIds().length === 0) {
            alert('Выберите специальность.');
            e.preventDefault();
            return false;
        }

        var rows = $('#jform_vyberite_usl .service__item');
        var legacy = buildLegacyPricesFromRows(rows);
        var payload = buildViglingPayload(rows);

        $('#jform_prices').val(JSON.stringify(legacy));
        $('#jform_vigling_services_payload').val(JSON.stringify(payload));
        $('#jform_vigling_stock_services_payload').val(JSON.stringify({version: 1, items: []}));
        syncCoursePayloadInput();
        syncSearchPayloadInput();
        persistDraftState();

        if (
            window.ViglingRecaptcha
            && typeof window.ViglingRecaptcha.getToken === 'function'
            && typeof window.ViglingRecaptcha.isEnabled === 'function'
            && window.ViglingRecaptcha.isEnabled()
        ) {
            e.preventDefault();

            if (recaptchaSubmitInFlight) {
                return false;
            }

            recaptchaSubmitInFlight = true;
            $('#reg-submit').prop('disabled', true).addClass('is-loading');

            window.ViglingRecaptcha.getToken('registration_submit')
                .then(function (token) {
                    if (!token) {
                        throw new Error('empty token');
                    }
                    $('#jform_recaptcha_token').val(token);
                    $('#jform_recaptcha_action').val('registration_submit');
                    recaptchaSubmitBypass = true;
                    form.trigger('submit');
                })
                .catch(function () {
                    showRecaptchaError();
                })
                .finally(function () {
                    recaptchaSubmitInFlight = false;
                    $('#reg-submit').prop('disabled', false).removeClass('is-loading');
                });

            return false;
        }

        return true;
    });

    syncUsernameWithEmail();
    if (!hasSubmittedData && !shouldRestoreDraftStateOnLoad()) {
        clearDraftState();
    }
    if (!hasSubmittedData && restoreDraftState()) {
        // restored from sessionStorage
    } else {
        setType(currentType);
        syncSpecialtyActiveState();
        if (typeSelectionLocked) {
            lockTypeSelection();
        } else {
            tabsRoot.hide();
            controlsBar.hide();
        }
    }
    $(document).on('change', '#jform_work_day .schedule-day-cb, #jform_work_day .schedule-from, #jform_work_day .schedule-to', function () {
        syncRegistrationScheduleRows();
        persistDraftState();
    });
    syncRegistrationScheduleRows();
    $(window).on('resize', function () {
        updateTabsContainerHeight();
    });
    stripStrayRegistrationControlText();
    if (window.MutationObserver && controlsBar.get(0)) {
        var strayTextObserver = new MutationObserver(function () {
            stripStrayRegistrationControlText();
        });
        strayTextObserver.observe(controlsBar.get(0), { childList: true, subtree: false });
    }
});
</script>