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

use Spatie\TypeScriptTransformer\Attributes as TSAttributes;

use SensitiveParameter;
use Throwable;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute as CoreAttributes;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\Files\Storage\IStorage;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IPreview;
use OCP\IRequest;
use OCP\Lock\ILockingProvider;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

use OCA\FilesArchive\Constants;
use OCA\FilesArchive\Controller\DTO;
use OCA\FilesArchive\Exceptions;
use OCA\FilesArchive\Service\ArchiveServiceFactory;
use OCA\FilesArchive\Storage\ArchiveStorage;
use OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Exceptions as ToolkitExceptions;
use OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException;
use OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Service\ArchiveService;

/**
 * AJAX endpoint for archive operations and info.
 */
#[TSAttributes\TypeScript]
class ArchiveController extends Controller
{
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\UtilTrait;
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\ResponseTrait;
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\LoggerTrait;
  use \OCA\FilesArchive\Scoped\OCA\RotDrop\Toolkit\Traits\NodeTrait;
  use TargetPathTrait;
  use ArchiveSizeLimitTrait;

  public const ARCHIVE_STATUS_OK = 0;
  public const ARCHIVE_STATUS_TOO_LARGE = (1 << 0);
  public const ARCHIVE_STATUS_BOMB = (1 << 1);

  public const ARCHIVE_INFO_DEFAULT_MOUNT_POINT = ArchiveService::ARCHIVE_INFO_DEFAULT_MOUNT_POINT;
  public const ARCHIVE_INFO_DEFAULT_TARGET_BASE_NAME = 'defaultTargetBaseName';

  /** @var string */
  private string $targetBaseNameTemplate;

  /** @var string */
  private string $mountPointTemplate;

  /** @var bool */
  private bool $autoRenameExtractTarget = false;

  /** @var string One of SettingsController::EXTRACT_TARGET_ON_CONFLICT_* */
  private string $extractTargetOnConflict = SettingsController::EXTRACT_TARGET_ON_CONFLICT_FAIL;

  /** @var null|int */
  private ?int $archiveSizeLimit = null;

  /** @var int */
  private int $archiveBombLimit = Constants::DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT;

  private bool $stripCommonPathPrefixDefault;

  // phpcs:ignore Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    ?string $appName,
    IRequest $request,
    IConfig $cloudConfig,
    private ArchiveServiceFactory $archiveServiceFactory,
    protected ContainerInterface $appContainer,
    protected IL10N $l,
    protected IPreview $previewManager,
    protected IRootFolder $rootFolder,
    protected LoggerInterface $logger,
    protected string $userId,
  ) {
    parent::__construct($appName, $request);

    $this->archiveBombLimit = $cloudConfig->getAppValue(
      $this->appName, SettingsController::ARCHIVE_SIZE_LIMIT, Constants::DEFAULT_ADMIN_ARCHIVE_SIZE_LIMIT);

    $this->archiveSizeLimit = $cloudConfig->getUserValue(
      $this->userId, $this->appName, SettingsController::ARCHIVE_SIZE_LIMIT, null);

    $this->targetBaseNameTemplate = $cloudConfig->getUserValue(
      $this->userId, $this->appName, SettingsController::EXTRACT_TARGET_TEMPLATE, SettingsController::FOLDER_TEMPLATE_DEFAULT);

    $this->mountPointTemplate = $cloudConfig->getUserValue(
      $this->userId, $this->appName, SettingsController::MOUNT_POINT_TEMPLATE, SettingsController::FOLDER_TEMPLATE_DEFAULT);

    $this->autoRenameExtractTarget = (bool)$cloudConfig->getUserValue(
      $this->userId, $this->appName, SettingsController::EXTRACT_TARGET_AUTO_RENAME, false);

    // Fall back to the legacy boolean setting when the conflict policy has
    // never been set explicitly, so that existing installations keep their
    // current behaviour.
    $this->extractTargetOnConflict = (string)$cloudConfig->getUserValue(
      $this->userId,
      $this->appName,
      SettingsController::EXTRACT_TARGET_ON_CONFLICT,
      $this->autoRenameExtractTarget
        ? SettingsController::EXTRACT_TARGET_ON_CONFLICT_RENAME
        : SettingsController::EXTRACT_TARGET_ON_CONFLICT_FAIL);
    if (!in_array($this->extractTargetOnConflict, SettingsController::EXTRACT_TARGET_ON_CONFLICT_VALUES, true)) {
      $this->extractTargetOnConflict = SettingsController::EXTRACT_TARGET_ON_CONFLICT_FAIL;
    }

    $stripCommonPathPrefixDefault = (bool)$cloudConfig->getAppValue(
      $this->appName,
      SettingsController::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT,
      SettingsController::STRIP_COMMON_PATH_PREFIX_DEFAULT);

    $this->stripCommonPathPrefixDefault = (bool)$cloudConfig->getUserValue(
      $this->userId, $this->appName, SettingsController::EXTRACT_STRIP_COMMON_PATH_PREFIX_DEFAULT,
      $stripCommonPathPrefixDefault);
  }
  // phpcs:enable

  /**
   * @param string $archivePath
   *
   * @param null|string $passPhrase
   *
   * @return DataResponse|JSONResponse
   */
  #[CoreAttributes\NoAdminRequired]
  #[CoreAttributes\FrontpageRoute(verb: 'POST', url: '/archive/info/{archivePath}')]
  public function info(string $archivePath, #[SensitiveParameter] ?string $passPhrase = null): DataResponse|JSONResponse
  {
    $archivePath = urldecode($archivePath);

    $userFolder = $this->rootFolder->getUserFolder($this->userId);
    if (empty($userFolder)) {
      throw new EnduserNotificationException($this->l->t('The user folder for user "%s" could not be opened.', $this->userId));
    }
    try {
      /** @var File $archiveFile */
      $archiveFile = $userFolder->get($archivePath);
    } catch (FileNotFoundException $e) {
      throw new EnduserNotificationException($this->l->t('The archive file "%s" could not be found on the server.', $archivePath));
    }

    $e = null;
    $archiveStatus = self::ARCHIVE_STATUS_OK;
    $httpStatus = Http::STATUS_BAD_REQUEST;
    $messages = [];
    $archiveInfo = null;
    /** @var ArchiveService $archiveService */
    try {
      $archiveService = $this->archiveServiceFactory->get($archiveFile);
      $archiveService->setSizeLimit($this->actualArchiveSizeLimit());
      $archiveService->open($archiveFile, password: $passPhrase);
      $archiveInfo = $archiveService->getArchiveInfo();
      $httpStatus = Http::STATUS_OK;
    } catch (ToolkitExceptions\ArchiveTooLargeException $e) {
      $this->logException($e);
      $archiveStatus = self::ARCHIVE_STATUS_TOO_LARGE;
      $uncompressedSize = $e->getActualSize();
      if ($uncompressedSize > $this->archiveBombLimit) {
        $archiveStatus |= self::ARCHIVE_STATUS_BOMB;
      }
    } catch (Throwable $e) {
      $this->logException($e);
    }

    if ($archiveInfo !== null) {
      $this->logInfo('ARCHIVE INFO ' . print_r($archiveInfo->toArray(), true));
      // tweak the mount point proposal according to the user preferences
      $archiveInfo = new DTO\ArchiveInfo(
        $archiveInfo,
        defaultMountPoint: $this->defaultMountPointName($archiveFile->getName()),
        defaultTargetBaseName: $this->defaultTargetBaseName($archiveFile->getName()),
      );
    }

    if (!empty($e)) {
      $exceptionMessage = $e->getMessage();
      if (empty($exceptionMessage)) {
        $messages[] = $this->l->t('Unable to open the archive file "%1$s": %2$s.', [
          $archivePath, get_class($e)
        ]);
      } else {
        $messages[] = $this->l->t('Error: %s', $exceptionMessage);
      }
    }

    return (new DTO\ArchiveInfoResponse(
      messages: $messages,
      archiveStatus: $archiveStatus,
      archiveInfo: $archiveInfo,
    ))->response($httpStatus);
  }

  /**
   * @param string $archivePath
   *
   * @param null|string $targetPath
   *
   * @param null|string $passPhrase
   *
   * @param bool $stripCommonPathPrefix
   *
   * @return DataResponse|JSONResponse
   */
  #[CoreAttributes\NoAdminRequired]
  #[CoreAttributes\FrontpageRoute(
    verb: 'POST',
    url: '/archive/extract/{archivePath}/{targetPath}',
    defaults: [
      'targetPath' => null,
    ],
  )]
  public function extract(string $archivePath, ?string $targetPath, #[SensitiveParameter] ?string $passPhrase = null, ?bool $stripCommonPathPrefix = null): DataResponse|JSONResponse
  {
    $archivePath = urldecode($archivePath);
    if ($targetPath) {
      $targetPath = urldecode($targetPath);
    }

    $userFolder = $this->rootFolder->getUserFolder($this->userId);
    try {
      /** @var File $archiveFile */
      $archiveFile = $userFolder->get($archivePath);
    } catch (FileNotFoundException $e) {
      throw new EnduserNotificationException($this->l->t('Unable to open the archive file "%s".', $archivePath));
    }

    try {
      $archiveStorage = new ArchiveStorage([
        ArchiveStorage::PARAMETER_ARCHIVE_FILE => $archiveFile,
        ArchiveStorage::PARAMETER_ARCHIVE_PASS_PHRASE => $passPhrase,
        ArchiveStorage::PARAMETER_APP_CONTAINER => $this->appContainer,
        ArchiveStorage::PARAMETER_ARCHIVE_SIZE_LIMIT => $this->actualArchiveSizeLimit(),
        ArchiveStorage::PARAMETER_STRIP_COMMON_PATH_PREFIX => $stripCommonPathPrefix ?? $this->stripCommonPathPrefixDefault,
      ]);
    } catch (ToolkitExceptions\ArchiveTooLargeException $e) {
      $uncompressedSize = $e->getActualSize();
      if ($uncompressedSize > $this->archiveBombLimit) {
        throw new EnduserNotificationException($this->l->t('The archive file "%1$s" appears to be a zip-bomb: uncompressed size %2$s > admin limit %3$s.', [
          $archivePath, $this->formatStorageValue($uncompressedSize), $this->formatStorageValue($this->archiveBombLimit)
        ]));
      } else {
        throw new EnduserNotificationException($this->l->t('The archive file "%1$s" is too large: uncompressed size %2$s > user limit %3$s.', [
          $archivePath, $this->formatStorageValue($uncompressedSize), $this->formatStorageValue($this->archiveSizeLimit)
        ]));
      }
    }

    list(
      'path' => $targetPath,
      'baseName' => $targetBaseName,
      'dirName' => $targetDirName,
    ) = $this->targetPathInfo($targetPath, $archivePath, 'extract');

    try {
      /** @var Folder $targetParent */
      $targetParent = $userFolder->get($targetDirName);
    } catch (Throwable $t) {
      $this->logException($e);
      throw new EnduserNotificationException($this->l->t('Unable to open the target parent folder "%s".', $targetDirName));
    }

    $mergeIntoExistingTarget = false;
    $mergeTargetFolder = null;
    $nonExistingTarget = $targetParent->getNonExistingName($targetBaseName);
    if ($nonExistingTarget != $targetBaseName) {
      switch ($this->extractTargetOnConflict) {
        case SettingsController::EXTRACT_TARGET_ON_CONFLICT_MERGE:
          // Extract into the existing folder, keeping everything which is not
          // part of the archive and overwriting same-named archive members.
          try {
            $mergeTargetFolder = $userFolder->get($targetPath);
          } catch (Throwable $t) {
            throw new EnduserNotificationException($this->l->t('Unable to open the target folder "%s".', $targetPath));
          }
          if (!$mergeTargetFolder instanceof Folder) {
            throw new EnduserNotificationException($this->l->t('The target path "%s" exists but is not a folder.', $targetPath));
          }
          $mergeIntoExistingTarget = true;
          break;
        case SettingsController::EXTRACT_TARGET_ON_CONFLICT_RENAME:
          $targetPath = $targetDirName . Constants::PATH_SEPARATOR . $nonExistingTarget;
          $targetBaseName = $nonExistingTarget;
          break;
        default:
          throw new EnduserNotificationException($this->l->t('The target folder "%s" already exists and the "on conflict" policy is to fail.', $targetPath));
      }
    }

    if ($mergeIntoExistingTarget) {
      // The target folder may be the root of a mount - a shared folder or an
      // external storage. It has to be addressed through its own storage and
      // internal path, not through the parent storage where the mount point
      // shadows the path (writing there would land in the parent storage).
      $targetStorage = $mergeTargetFolder->getStorage();
      $targetInternalPath = $mergeTargetFolder->getInternalPath();
    } else {
      $targetStorage = $targetParent->getStorage();
      $targetInternalPath = ltrim(
        $targetParent->getInternalPath() . Constants::PATH_SEPARATOR . $targetBaseName,
        Constants::PATH_SEPARATOR,
      );
    }

    /** @var ILockingProvider $lockingProvider */
    $lockingProvider = $this->appContainer->get(ILockingProvider::class);

    $locked = false;
    try {
      $targetStorage->acquireLock($targetInternalPath, ILockingProvider::LOCK_EXCLUSIVE, $lockingProvider);
      $locked = true;
      if (!$this->copyArchiveToStorage($archiveStorage, $targetStorage, Constants::PATH_SEPARATOR, $targetInternalPath, $mergeIntoExistingTarget)) {
        throw new Exceptions\Exception($mergeIntoExistingTarget
          ? $this->l->t('not all archive members could be written; the existing folder has been partially updated')
          : $this->l->t(
            'not all archive members could be extracted (missing or wrong password, a member which cannot be read such as a symbolic link, or the target storage refused the data)'
          ));
      }
      $targetStorage->releaseLock($targetInternalPath, ILockingProvider::LOCK_EXCLUSIVE, $lockingProvider);
      $locked = false;
      $targetStorage->getScanner()->scan($targetInternalPath);
    } catch (Throwable $t) {
      $this->logException($t);
      if ($locked) {
        try {
          $targetStorage->releaseLock($targetInternalPath, ILockingProvider::LOCK_EXCLUSIVE, $lockingProvider);
        } catch (Throwable $tt) {
          $this->logException($tt, 'Unable to unlock ' . $targetInternalPath);
        }
      }
      try {
        // try to cleanup if possible: the target folder was created by this
        // run, so the partial result can be removed. When merging into a
        // pre-existing folder this must not happen - it would destroy the
        // files which were already there.
        $targetStorage->getScanner()->scan($targetInternalPath);
        if (!$mergeIntoExistingTarget) {
          $targetFolder = $userFolder->get($targetPath);
          $targetFolder->delete();
        }
      } catch (FileNotFoundException $e) {
        // really ignore this one: nothing to be cleaned up
      } catch (Throwable $tt) {
        $this->logException($tt, 'Unable to cleanup target path.');
        // otherwise ignore
      }

      // Some drivers like to throw exceptions with invalid encoding ...
      $exceptionMessage = mb_scrub($t->getMessage(), 'UTF-8');
      throw new EnduserNotificationException(
        $this->l->t('Unable to extract "%1$s" to "%2$s": "%3$s".', [
          $archivePath, $targetPath, $exceptionMessage
        ]),
        previous: $t,
      );
    }

    /** @var Folder $targetFolder */
    $targetFolder = $userFolder->get($targetPath);

    $messages = [ $this->l->t('Extracting "%1$s" to "%2$s" succeeded.', [ $archivePath, $targetPath ]) ];

    // Warn about archive members which collapse onto the same name after
    // Unicode normalization: only one of them could be extracted as a distinct
    // file, the others would otherwise be lost without notice.
    try {
      $archiveService = $this->archiveServiceFactory->get($archiveFile);
      $archiveService->setSizeLimit($this->actualArchiveSizeLimit());
      $archiveService->open($archiveFile, password: $passPhrase);
      foreach ($archiveService->getCollidingMembers() as $rawNames) {
        $messages[] = $this->l->t(
          'Warning: the archive members %1$s map to the same name after Unicode normalization; only one of them could be extracted.',
          [ '"' . implode('", "', $rawNames) . '"' ],
        );
      }
      $archiveService->close();
    } catch (Throwable $t) {
      $this->logException($t, 'Unable to check the archive for colliding member names.');
    }

    return (new DTO\ArchiveExtractResponse(
      archivePath: $archivePath,
      targetFileId: $targetFolder->getId(),
      targetPath: $targetPath,
      targetFolder: $this->formatNode($targetFolder),
      messages: $messages,
    ))->response();
  }

  /**
   * Recursively copy the virtual archive storage to a real storage.
   *
   * This deliberately does not use IStorage::copyFromStorage(): its stream
   * based fallback hands every archive member to IStorage::writeStream() as an
   * unknown-size, non-seekable stream. Object store backends cannot upload
   * such a stream in a single PUT once it grows beyond their single-part limit
   * (100 MiB by default for the S3 backends): they buffer the first 100 MiB,
   * then try to rewind the original stream and fail with "Unable to seek to
   * stream position 0". The abort silently truncated the extraction - and the
   * partial result was still reported as a success.
   *
   * Copying through IStorage::fopen() lets every backend use its own buffered
   * upload path instead. The copied size is checked afterwards so that a
   * backend which silently drops an upload is reported rather than being
   * mistaken for success.
   *
   * When merging into a pre-existing folder ($merge), existing directories
   * are reused and same-named files are overwritten. A file which occupies
   * the name of an archive directory is replaced by that directory; an
   * existing directory is never replaced by an archive file, that member is
   * reported as failed instead so that no folder tree is destroyed silently.
   *
   * @param IStorage $sourceStorage Virtual storage of the archive.
   * @param IStorage $targetStorage Storage the archive is extracted to.
   * @param string $sourcePath Path inside $sourceStorage.
   * @param string $targetPath Path inside $targetStorage.
   * @param bool $merge Reuse and update an existing target tree.
   *
   * @return bool Whether everything has been copied.
   */
  private function copyArchiveToStorage(
    IStorage $sourceStorage,
    IStorage $targetStorage,
    string $sourcePath,
    string $targetPath,
    bool $merge = false,
  ):bool {
    if ($sourceStorage->is_dir($sourcePath)) {
      $targetExists = false;
      if ($merge) {
        $targetExists = $targetStorage->file_exists($targetPath);
        if ($targetExists && !$targetStorage->is_dir($targetPath)) {
          // A file occupies the name of this directory: the archive wins.
          if (!$targetStorage->unlink($targetPath)) {
            $this->logError('Unable to replace the file ' . $targetPath . ' by the directory of the same name');
            return false;
          }
          $targetExists = false;
        }
      }
      if (!$targetExists && !$targetStorage->mkdir($targetPath)) {
        $this->logError('Unable to create extraction target directory ' . $targetPath);
        return false;
      }
      $directoryHandle = $sourceStorage->opendir($sourcePath);
      if (!is_resource($directoryHandle)) {
        $this->logError('Unable to read archive directory ' . $sourcePath);
        return false;
      }
      $result = true;
      while ($result && ($name = readdir($directoryHandle)) !== false) {
        if ($name === '.' || $name === '..') {
          continue;
        }
        $result = $this->copyArchiveToStorage(
          $sourceStorage,
          $targetStorage,
          rtrim($sourcePath, Constants::PATH_SEPARATOR) . Constants::PATH_SEPARATOR . $name,
          ($targetPath === ''
            ? ''
            : rtrim($targetPath, Constants::PATH_SEPARATOR) . Constants::PATH_SEPARATOR) . $name,
          $merge,
        );
      }
      closedir($directoryHandle);
      return $result;
    }

    if (!$sourceStorage->is_file($sourcePath)) {
      $this->logError('Archive member is neither a file nor a directory: ' . $sourcePath);
      return false;
    }

    if ($merge && $targetStorage->file_exists($targetPath) && $targetStorage->is_dir($targetPath)) {
      // Do not destroy an existing directory tree in order to write a file.
      $this->logError('Cannot extract the file ' . $sourcePath . ': "' . $targetPath . '" is an existing directory');
      return false;
    }

    $sourceHandle = $sourceStorage->fopen($sourcePath, 'r');
    if ($sourceHandle === false) {
      $this->logError('Unable to open archive member ' . $sourcePath);
      return false;
    }
    $targetHandle = $targetStorage->fopen($targetPath, 'w');
    if ($targetHandle === false) {
      fclose($sourceHandle);
      $this->logError('Unable to open extraction target ' . $targetPath);
      return false;
    }

    $writtenSize = stream_copy_to_stream($sourceHandle, $targetHandle);
    fclose($sourceHandle);
    $closed = fclose($targetHandle);
    if ($writtenSize === false || !$closed) {
      $this->logError('Unable to write archive member ' . $sourcePath . ' to ' . $targetPath);
      return false;
    }

    $expectedSize = $sourceStorage->filesize($sourcePath);
    if ($expectedSize !== false && (int)$expectedSize !== $writtenSize) {
      $this->logError('Short write for ' . $sourcePath . ': expected ' . (int)$expectedSize . ' bytes, copied ' . $writtenSize);
      return false;
    }
    if ($expectedSize !== false) {
      $actualSize = $targetStorage->filesize($targetPath);
      if ($actualSize === false || (int)$actualSize !== (int)$expectedSize) {
        $this->logError('Size mismatch for ' . $targetPath . ': expected ' . (int)$expectedSize . ' bytes, storage reports ' . var_export($actualSize, true));
        return false;
      }
    }

    return true;
  }
}
