<?php
/**
 * Archive Manager for Nextcloud
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2022-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *"
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace OCA\FilesArchive\Controller;

use InvalidArgumentException;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute as CoreAttributes;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

use OCA\FilesArchive\Constants;
use OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException;

/**
 * Settings-controller for both, personal and admin, settings.
 */
class SettingsController extends Controller
{
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\UtilTrait;
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\ResponseTrait;
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\LoggerTrait;

  public const DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT = Constants::DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT;

  private const ADMIN_SETTING = 'Admin';

  public const ARCHIVE_SIZE_LIMIT = 'archiveSizeLimit';
  public const ARCHIVE_SIZE_LIMIT_ADMIN = self::ARCHIVE_SIZE_LIMIT . self::ADMIN_SETTING;

  /**
   * @var array<string, array>
   *
   * Admin settings with r/w flag and default value (booleans)
   */
  const ADMIN_SETTINGS = [
    self::ARCHIVE_SIZE_LIMIT => [ 'rw' => true, 'default' => self::DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT ],
    self::MOUNT_DISABLED => [ 'rw' => true, 'default' => self::MOUNT_DISABLED_DEFAULT ],
    self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT => [
      'rw' => true, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
    self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT => [
      'rw' => true, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
  ];

  public const STRIP_COMMON_PATH_PREFIX_DEFAULT = false;

  public const MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT = 'mountStripCommonPathPrefixDefault';
  public const MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN =
    self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT . self::ADMIN_SETTING;

  public const EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT = 'extractStripCommonPathPrefixDefault';
  public const EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN =
    self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT . self::ADMIN_SETTING;

  public const MOUNT_POINT_AUTO_RENAME = 'mountPointAutoRename';

  /**
   * Legacy boolean setting: automatically rename the target folder when it
   * already exists. Superseded by EXTRACT_TARGET_ON_CONFLICT, but still read
   * as the fallback for users which have it set.
   */
  public const EXTRACT_TARGET_AUTO_RENAME = 'extractTargetAutoRename';

  /**
   * What to do when the extraction target folder already exists.
   */
  public const EXTRACT_TARGET_ON_CONFLICT = 'extractTargetOnConflict';

  /** Fail the extraction when the target folder already exists. */
  public const EXTRACT_TARGET_ON_CONFLICT_FAIL = 'fail';

  /** Extract into a new folder with a non-clashing name. */
  public const EXTRACT_TARGET_ON_CONFLICT_RENAME = 'rename';

  /** Merge into the existing folder, overwriting same-named archive members. */
  public const EXTRACT_TARGET_ON_CONFLICT_MERGE = 'merge';

  /** @var array<string> Accepted values of EXTRACT_TARGET_ON_CONFLICT. */
  public const EXTRACT_TARGET_ON_CONFLICT_VALUES = [
    self::EXTRACT_TARGET_ON_CONFLICT_FAIL,
    self::EXTRACT_TARGET_ON_CONFLICT_RENAME,
    self::EXTRACT_TARGET_ON_CONFLICT_MERGE,
  ];

  public const ARCHIVE_FILE_NAME_PLACEHOLDER = '{archiveFileName}';

  public const FOLDER_TEMPLATE_DEFAULT = self::ARCHIVE_FILE_NAME_PLACEHOLDER;

  public const MOUNT_POINT_TEMPLATE = 'mountPointTemplate';

  public const EXTRACT_TARGET_TEMPLATE = 'extractTargetTemplate';

  public const MOUNT_BACKGROUND_JOB = 'mountBackgroundJob';
  public const MOUNT_BACKGROUND_JOB_DEFAULT = false;

  public const EXTRACT_BACKGROUND_JOB = 'extractBackgroundJob';
  public const EXTRACT_BACKGROUND_JOB_DEFAULT = false;

  public const MOUNT_BY_LEFT_CLICK = 'mountByLeftClick';
  public const MOUNT_BY_LEFT_CLICK_DEFAULT = false;

  public const MOUNT_DISABLED = 'mountDisabled';
  public const MOUNT_DISABLED_DEFAULT = false;
  public const MOUNT_DISABLED_ADMIN = self::MOUNT_DISABLED . self::ADMIN_SETTING;

  /**
   * @var array<string, array>
   *
   * Personal settings with r/w flag and default value (booleans)
   */
  const PERSONAL_SETTINGS = [
    self::ARCHIVE_SIZE_LIMIT => [ 'rw' => true, ],
    self::ARCHIVE_SIZE_LIMIT_ADMIN => [ 'rw' => false, 'default' => self::DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT ],
    self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT => [
      'rw' => true, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
    self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN => [
      'rw' => false, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
    self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT => [
      'rw' => true, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
    self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN => [
      'rw' => false, 'default' => self::STRIP_COMMON_PATH_PREFIX_DEFAULT,
    ],
    self::MOUNT_POINT_AUTO_RENAME => [ 'rw' => true, 'default' => false, ],
    self::EXTRACT_TARGET_AUTO_RENAME => [ 'rw' => true, 'default' => false, ],
    self::EXTRACT_TARGET_ON_CONFLICT => [
      'rw' => true, 'default' => self::EXTRACT_TARGET_ON_CONFLICT_FAIL,
    ],
    self::MOUNT_POINT_TEMPLATE => [ 'rw' => true, 'default' => self::FOLDER_TEMPLATE_DEFAULT ],
    self::EXTRACT_TARGET_TEMPLATE => [ 'rw' => true, 'default' => self::FOLDER_TEMPLATE_DEFAULT ],
    self::MOUNT_BACKGROUND_JOB => [ 'rw' => true, 'default' => self::MOUNT_BACKGROUND_JOB_DEFAULT ],
    self::EXTRACT_BACKGROUND_JOB => [ 'rw' => true, 'default' => self::EXTRACT_BACKGROUND_JOB_DEFAULT ],
    self::MOUNT_BY_LEFT_CLICK => [ 'rw' => true, 'default' => self::MOUNT_BY_LEFT_CLICK_DEFAULT ],
    self::MOUNT_DISABLED => [ 'rw' => true, 'default' => self::MOUNT_DISABLED_DEFAULT ],
    self::MOUNT_DISABLED_ADMIN => [ 'rw' => false, 'default' => self::MOUNT_DISABLED_DEFAULT ],
  ];

  // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    string $appName,
    IRequest $request,
    private $userId,
    private IConfig $config,
    private IAppConfig $appConfig,
    private IUserConfig $userConfig,
    protected ContainerInterface $appContainer,
    protected IL10N $l,
    protected LoggerInterface $logger,
  ) {
    parent::__construct($appName, $request);
  }
  // phpcs:enable

  /**
   * @param string $setting
   *
   * @param mixed $value
   *
   * @param bool $force
   *
   * @return DataResponse
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\FilesArchive\Settings\Admin::class)]
  #[CoreAttributes\FrontpageRoute(verb: 'POST', url: '/settings/admin/{setting}')]
  public function setAdmin(string $setting, mixed $value, bool $force = false): DataResponse
  {
    if (!isset(self::ADMIN_SETTINGS[$setting])) {
      throw new EnduserNotificationException($this->l->t('Unknown admin setting: "%1$s"', $setting));
    }
    if (!(self::ADMIN_SETTINGS[$setting]['rw'] ?? false)) {
      throw new EnduserNotificationException($this->l->t('The admin setting "%1$s" is read-only', $setting));
    }
    $oldValue = $this->config->getAppValue(
      $this->appName,
      $setting,
      self::ADMIN_SETTINGS[$setting]['default'] ?? null
    );
    switch ($setting) {
      case self::ARCHIVE_SIZE_LIMIT:
        try {
          $newValue = $this->parseMemorySize($value);
        } catch (InvalidArgumentException $t) {
          throw new EnduserNotificationException($t->getMessage());
        }
        break;
      case self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
      case self::MOUNT_DISABLED:
      case self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
        $oldValue = filter_var($oldValue, FILTER_VALIDATE_BOOLEAN);
        $newValue = filter_var($value, FILTER_VALIDATE_BOOLEAN, ['flags' => FILTER_NULL_ON_FAILURE]);
        if ($newValue === null) {
          throw new EnduserNotificationException(
            $this->l->t('Value "%1$s" for setting "%2$s" is not convertible to boolean.', [
              $value, $setting,
            ]));
        }
        if ($newValue === (self::ADMIN_SETTINGS[$setting]['default'] ?? false)) {
          $newValue = null;
        }
        break;
      default:
        throw new EnduserNotificationException($this->l->t('Unknown admin setting: "%1$s"', $setting));
    }

    if ($newValue === null) {
      $this->config->deleteAppValue($this->appName, $setting);
      $newValue = self::ADMIN_SETTINGS[$setting]['default'] ?? null;
    } else {
      if (is_bool($newValue)) {
        // bool is not accepted by the deprecated setAppValue()
        $this->appConfig->setValueBool($this->appName, $setting, $newValue);
      } else {
        $this->config->setAppValue($this->appName, $setting, $newValue);
      }
    }

    switch ($setting) {
      case self::ARCHIVE_SIZE_LIMIT:
        $humanValue = $newValue === null ? '' : $this->formatStorageValue($newValue);
        break;
      default:
        $humanValue = $value;
        break;
    }

    return new DataResponse([
      'newValue' => $newValue,
      'oldValue' => $oldValue,
      'humanValue' => $humanValue,
    ]);
  }

  /**
   * @param string $setting
   *
   * @return DataResponse
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\FilesArchive\Settings\Admin::class)]
  #[CoreAttributes\FrontpageRoute(
    verb: 'GET',
    url: '/settings/admin/{setting}',
    requirements: [ 'setting' => '^.+$' ],
  )]
  #[CoreAttributes\FrontpageRoute(
    verb: 'GET',
    url: '/settings/admin',
    postfix: '.all',
  )]
  public function getAdmin(?string $setting = null): DataResponse
  {
    if ($setting === null) {
      $allSettings = self::ADMIN_SETTINGS;
    } else {
      if (!isset(self::ADMIN_SETTINGS[$setting])) {
        throw new EnduserNotificationException($this->l->t('Unknown admin setting: "%1$s"', $setting));
      }
      $allSettings = [ $setting => self::ADMIN_SETTINGS[$setting] ];
    }
    $results = [];
    foreach (array_keys($allSettings) as $oneSetting) {
      $value = $this->config->getAppValue(
        $this->appName,
        $oneSetting,
        self::ADMIN_SETTINGS[$oneSetting]['default'] ?? null);
      $humanValue = $value;
      switch ($oneSetting) {
        case self::ARCHIVE_SIZE_LIMIT:
          if ($value !== null) {
            $value = (int)$value;
            $humanValue = $this->formatStorageValue($value);
          } else {
            $humanValue = '';
          }
          break;
        case self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
        case self::MOUNT_DISABLED:
        case self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
          $value = (bool)$value;
          $humanValue = $value;
          break;
        default:
          throw new EnduserNotificationException($this->l->t('Unknown admin setting: "%1$s"', $oneSetting));
      }
      $results[$oneSetting] = $value;
      $results['human' . ucfirst($oneSetting)] = $humanValue;
    }

    if ($setting === null) {
      return new DataResponse($results);
    } else {
      return new DataResponse([
        'value' => $results[$setting],
        'humanValue' => $results['human' . ucfirst($setting)],
      ]);
    }
  }

  /**
   * Set a personal setting value.
   *
   * @param string $setting
   *
   * @param mixed $value
   *
   * @return Response
   */
  #[CoreAttributes\NoAdminRequired]
  #[CoreAttributes\FrontpageRoute(verb: 'POST', url: '/settings/personal/{setting}')]
  public function setPersonal(string $setting, mixed $value): Response
  {
    if (!isset(self::PERSONAL_SETTINGS[$setting])) {
      throw new EnduserNotificationException($this->l->t('Unknown personal setting: "%1$s"', $setting));
    }
    if (!(self::PERSONAL_SETTINGS[$setting]['rw'] ?? false)) {
      throw new EnduserNotificationException($this->l->t('The personal setting "%1$s" is read-only', $setting));
    }
    $oldValue = $this->config->getUserValue(
      $this->userId,
      $this->appName,
      $setting,
      self::PERSONAL_SETTINGS[$setting]['default'] ?? null);
    switch ($setting) {
      case self::ARCHIVE_SIZE_LIMIT:
        try {
          $newValue = $this->parseMemorySize($value);
        } catch (InvalidArgumentException $t) {
          throw new EnduserNotificationException($t->getMessage());
        }
        break;
      case self::EXTRACT_TARGET_ON_CONFLICT:
        if (!in_array($value, self::EXTRACT_TARGET_ON_CONFLICT_VALUES, true)) {
          throw new EnduserNotificationException($this->l->t(
            'Value "%1$s" for setting "%2$s" is not one of "%3$s".', [
              $value, $setting, implode('", "', self::EXTRACT_TARGET_ON_CONFLICT_VALUES),
            ]));
        }
        $newValue = $value;
        break;
      case self::EXTRACT_BACKGROUND_JOB:
      case self::EXTRACT_TARGET_AUTO_RENAME:
      case self::MOUNT_BACKGROUND_JOB:
      case self::MOUNT_BY_LEFT_CLICK:
      case self::MOUNT_POINT_AUTO_RENAME:
        $oldValue = filter_var($oldValue, FILTER_VALIDATE_BOOLEAN);
        $newValue = filter_var($value, FILTER_VALIDATE_BOOLEAN, ['flags' => FILTER_NULL_ON_FAILURE]);
        if ($newValue === null) {
          throw new EnduserNotificationException(
            $this->l->t('Value "%1$s" for setting "%2$s" is not convertible to boolean.', [
              $value, $setting,
            ]));
        }
        if ($newValue === (self::PERSONAL_SETTINGS[$setting]['default'] ?? false)) {
          $newValue = null;
        }
        break;
      case self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
      case self::MOUNT_DISABLED:
      case self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
        $oldValue = filter_var(
          $this->config->getUserValue(
            $this->userId, $this->appName, $setting, $this->administrativeDefault($setting)),
          FILTER_VALIDATE_BOOLEAN);
        $newValue = filter_var($value, FILTER_VALIDATE_BOOLEAN, ['flags' => FILTER_NULL_ON_FAILURE]);
        if ($newValue === null) {
          throw new EnduserNotificationException(
            $this->l->t('Value "%1$s" for setting "%2$s" is not convertible to boolean.', [
              $value, $setting,
            ]));
        }
        // The personal value overrides the administrative default in both
        // directions, so it has to be recorded even when it happens to match
        // the current default.
        break;
      case self::MOUNT_POINT_TEMPLATE:
      case self::EXTRACT_TARGET_TEMPLATE:
        if (empty($value)) {
          $newValue = null;
          break;
        }
        $newValue = strip_tags($value);
        if ($newValue == self::PERSONAL_SETTINGS[$setting]['default']) {
          $newValue = null;
          break;
        }
        if (strpos($newValue, self::ARCHIVE_FILE_NAME_PLACEHOLDER) === false) {
          throw new EnduserNotificationException($this->l->t(
            'The target folder template "%1$s" must contain the archive file placeholder "%2$s".', [
              $newValue, self::ARCHIVE_FILE_NAME_PLACEHOLDER,
            ]));
        }
        break;
      default:
        throw new EnduserNotificationException($this->l->t('Unknown personal setting: "%s".', [ $setting ]));
    }

    if ($newValue === null) {
      $this->config->deleteUserValue($this->userId, $this->appName, $setting);
      $newValue = self::PERSONAL_SETTINGS[$setting]['default'] ?? null;
    } else {
      if (is_bool($newValue)) {
        // bool is not accepted by the deprecated setUserValue()
        $this->userConfig->setValueBool($this->userId, $this->appName, $setting, $newValue);
      } else {
        $this->config->setUserValue($this->userId, $this->appName, $setting, $newValue);
      }
    }

    switch ($setting) {
      case self::ARCHIVE_SIZE_LIMIT:
        $humanValue = $newValue === null ? '' : $this->formatStorageValue($newValue);
        break;
      default:
        $humanValue = $value;
        break;
    }

    return new DataResponse([
      'newValue' => $newValue,
      'oldValue' => $oldValue,
      'humanValue' => $humanValue,
    ]);
  }

  /**
   * Get one or all personal settings.
   *
   * @param null|string $setting If null get all settings, otherwise just the
   * requested one.
   *
   * @return Response
   */
  #[CoreAttributes\NoAdminRequired]
  #[CoreAttributes\FrontpageRoute(
    verb: 'GET',
    url: '/settings/personal/{setting}',
    requirements: [ 'setting' => '^.+$' ],
  )]
  #[CoreAttributes\FrontpageRoute(
    verb: 'GET',
    url: '/settings/personal',
    postfix: '.all',
  )]
  public function getPersonal(?string $setting = null): Response
  {
    if ($setting === null) {
      $allSettings = self::PERSONAL_SETTINGS;
    } else {
      if (!isset(self::PERSONAL_SETTINGS[$setting])) {
        throw new EnduserNotificationException($this->l->t('Unknown personal setting: "%1$s"', $setting));
      }
      $allSettings = [ $setting => self::PERSONAL_SETTINGS[$setting] ];
    }
    $results = [];
    foreach (array_keys($allSettings) as $oneSetting) {
      if (str_ends_with($oneSetting, self::ADMIN_SETTING)) {
        $adminKey = substr($oneSetting, 0, -strlen(self::ADMIN_SETTING));
        $value = $this->config->getAppValue(
          $this->appName,
          $adminKey,
          self::ADMIN_SETTINGS[$adminKey]['default'] ?? null,
        );
      } elseif ($oneSetting === self::EXTRACT_TARGET_ON_CONFLICT) {
        // Mirror the fallback in ArchiveController: when the policy has never
        // been stored, the legacy auto-rename flag decides what is used, and
        // the API has to report the effective policy. An explicitly stored
        // value (including "fail") stays authoritative.
        $value = $this->config->getUserValue($this->userId, $this->appName, $oneSetting, null);
        if ($value === null) {
          $legacyAutoRename = (bool)$this->config->getUserValue(
            $this->userId, $this->appName, self::EXTRACT_TARGET_AUTO_RENAME, false);
          $value = $legacyAutoRename
            ? self::EXTRACT_TARGET_ON_CONFLICT_RENAME
            : self::EXTRACT_TARGET_ON_CONFLICT_FAIL;
        } elseif (!in_array($value, self::EXTRACT_TARGET_ON_CONFLICT_VALUES, true)) {
          $value = self::EXTRACT_TARGET_ON_CONFLICT_FAIL;
        }
      } elseif ($oneSetting === self::MOUNT_DISABLED
                || $oneSetting === self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT
                || $oneSetting === self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT) {
        // the administrative value is only the default for the personal one
        $value = $this->config->getUserValue(
          $this->userId,
          $this->appName,
          $oneSetting,
          $this->administrativeDefault($oneSetting));
      } else {
        $value = $this->config->getUserValue(
          $this->userId,
          $this->appName,
          $oneSetting,
          self::PERSONAL_SETTINGS[$oneSetting]['default'] ?? null);
      }
      $humanValue = $value;
      switch ($oneSetting) {
        case self::ARCHIVE_SIZE_LIMIT:
        case self::ARCHIVE_SIZE_LIMIT_ADMIN:
          if ($value !== null) {
            $value = (int)$value;
            $humanValue = $this->formatStorageValue($value);
          } else {
            $humanValue = '';
          }
          break;
        case self::EXTRACT_TARGET_TEMPLATE:
        case self::MOUNT_POINT_TEMPLATE:
          $humanValue = $value;
          break;
        case self::EXTRACT_TARGET_ON_CONFLICT:
          $humanValue = $value;
          break;
        case self::EXTRACT_BACKGROUND_JOB:
        case self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
        case self::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN:
        case self::EXTRACT_TARGET_AUTO_RENAME:
        case self::MOUNT_BACKGROUND_JOB:
        case self::MOUNT_BY_LEFT_CLICK:
        case self::MOUNT_DISABLED:
        case self::MOUNT_DISABLED_ADMIN:
        case self::MOUNT_POINT_AUTO_RENAME:
        case self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT:
        case self::MOUNT_STRIP_COMMON_PATH_PREFIX_DEFAULT_ADMIN:
          $value = !!$value;
          break;
        default:
          throw new EnduserNotificationException($this->l->t('Unknown personal setting: "%1$s"', $oneSetting));
      }
      $results[$oneSetting] = $value;
      $results['human' . ucfirst($oneSetting)] = $humanValue;
    }

    if ($setting === null) {
      return new DataResponse($results);
    } else {
      return new DataResponse([
        'value' => $results[$setting],
        'humanValue' => $results['human' . ucfirst($setting)],
      ]);
    }
  }

  /**
   * The administrative settings which also exist as personal settings only
   * define the instance-wide default, the users may override them in both
   * directions.
   *
   * @param string $setting
   *
   * @return bool
   */
  private function administrativeDefault(string $setting): bool
  {
    return (bool)$this->config->getAppValue(
      $this->appName, $setting, self::ADMIN_SETTINGS[$setting]['default'] ?? false);
  }

  /**
   * @param string $stringValue
   *
   * @return null|string
   *
   * @throws InvalidArgumentException
   */
  private function parseMemorySize(string $stringValue): ?string
  {
    if ($stringValue === '') {
      $stringValue = null;
    }
    if ($stringValue === null) {
      return $stringValue;
    }
    $newValue = $this->storageValue($stringValue);
    if (!is_int($newValue) && !is_float($newValue)) {
      throw new InvalidArgumentException($this->l->t('Unable to parse memory size limit "%s"', $stringValue));
    }
    if (empty($newValue)) {
      $newValue = null;
    }
    return $newValue;
  }
}
