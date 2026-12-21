<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class WorkbookCleaner
{
    public const CURRENT_VALIDATION_VERSION = 4;

    private const REQUIRED_FIELDS = [
        'student_id',
        'lrn',
        'sex',
        'year_level',
        'birthdate',
        'contact_number',
        'email',
    ];

    private const EDITABLE_FIELDS = [
        'student_id' => 'Student ID No.',
        'student_name' => 'Student Name',
        'philsys_id' => 'PhilSys ID No.',
        'lrn' => 'LRN',
        'fourps_id' => "4P's ID No.",
        'sex' => 'Sex',
        'birthdate' => 'Birthdate',
        'year_level' => 'Year Level',
        'contact_number' => 'Contact Number',
        'email' => 'Email',
        'hei_name' => 'HEI / Institution',
    ];

    private const HEADER_ALIASES = [
        'student_id' => ['studentidno', 'studentidnumber', 'studentid', 'studentno', 'studentnumber', 'idnumberofstudent'],
        'student_name' => ['studentname', 'studentsname', 'fullname', 'name', 'nameofstudent'],
        'student_profile' => ['studentprofile', 'studentsprofile', 'profileofstudent'],
        'philsys_id' => ['philsysidno', 'philsysidnumber', 'philsysid'],
        'lrn' => ['lrn', 'learnerreferencenumber', 'learnersreferencenumber'],
        'fourps_id' => ['4psidno', '4psidnumber', '4psid', '4psnumber'],
        'sex' => ['sex', 'gender', 'sexofstudent', 'studentsex', 'genderofstudent'],
        'birthdate' => ['birthdate', 'birthdateofstudent', 'dateofbirth', 'dateofbirthofstudent', 'dob'],
        'year_level' => ['yearlevel', 'yearofstudy', 'year', 'yearlevelofstudent', 'yearlevelincollege', 'yearofcollege'],
        'contact_number' => ['contactnumber', 'contactno', 'mobilenumber', 'mobile', 'phonenumber', 'contact'],
        'email' => ['email', 'emailaddress'],
        'hei_name' => ['hei', 'heiname', 'heiinstitution', 'institution', 'institutionname', 'highereducationinstitution', 'school', 'schoolname', 'nameofschool', 'university', 'universityname', 'college', 'collegename'],
        'hei_reference' => ['heiuui', 'heiuii', 'heiuiid', 'heiuniqueinstitutionidentifier', 'heiunitidentifier'],
    ];

    private const CONTACT_PLACEHOLDER = '12345678910';

    private const EMAIL_PLACEHOLDER = 'none@none.none';

    private const LRN_PLACEHOLDER = '0';

    private const HEI_REPOSITORY_FILE = 'hei-repository.xlsx';

    private const HEI_LOOKUP_VERSION = 6;

    private const MAX_IMPORT_COLUMNS = 256;

    /**
     * Read an uploaded workbook, safely standardize unambiguous fields, and build an audit trail.
     *
     * @return array<string, mixed>
     */
    public function import(string $path, string $originalName): array
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadEmptyCells(false);
        $spreadsheet = $reader->load($path);
        $worksheet = $spreadsheet->getActiveSheet();
        $highestColumn = $worksheet->getHighestDataColumn();
        $columnCount = Coordinate::columnIndexFromString($highestColumn);

        if ($columnCount > self::MAX_IMPORT_COLUMNS) {
            $spreadsheet->disconnectWorksheets();

            throw new InvalidArgumentException('The workbook contains data beyond column 256. Remove unrelated columns and try again.');
        }

        $header = $this->findHeader($worksheet, $columnCount);
        $headers = $header['headers'];
        $fieldColumns = $header['field_columns'];
        $lastDataRow = $worksheet->getHighestDataRow();
        $sourceSheetIndex = $spreadsheet->getActiveSheetIndex();
        $skipSecondTemplateRow = $header['row_number'] === 1
            && $this->hasKnownTemplateSignature($headers, $fieldColumns);
        $districtPartylistColumn = null;

        for ($column = 1; $column <= $columnCount; $column++) {
            $coordinate = Coordinate::stringFromColumnIndex($column).$header['row_number'];

            if ($this->normalizeHeader((string) $worksheet->getCell($coordinate)->getFormattedValue()) === 'districtpartylist') {
                $districtPartylistColumn = $column - 1;

                break;
            }
        }

        if ($skipSecondTemplateRow) {
            $fieldColumns = $this->mapTemplateSubheaderFields(
                $worksheet,
                $header['row_number'] + 1,
                $columnCount,
                $fieldColumns,
            );
        }

        $missingFields = array_values(array_diff(self::REQUIRED_FIELDS, array_keys($fieldColumns)));

        foreach ($missingFields as $field) {
            $fieldColumns[$field] = count($headers);
            $headers[] = self::EDITABLE_FIELDS[$field];
        }

        $state = [
            'job_id' => '',
            'original_name' => $originalName,
            'source_sheet_index' => $sourceSheetIndex,
            'source_header_row' => $header['row_number'],
            'source_column_count' => $columnCount,
            'headers' => $headers,
            'field_columns' => $fieldColumns,
            'records' => [],
            'skipped_rows' => [],
            'audit' => [],
            'created_at' => now()->toIso8601String(),
        ];
        $sourceHeiNames = [];

        for ($rowNumber = $header['row_number'] + 1; $rowNumber <= $lastDataRow; $rowNumber++) {
            $values = [];
            $excelBirthdate = null;

            for ($column = 1; $column <= $columnCount; $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column).$rowNumber;
                $cell = $worksheet->getCell($coordinate);
                $value = $cell->getFormattedValue();

                if (
                    ($fieldColumns['birthdate'] ?? null) === $column - 1
                    && ExcelDate::isDateTime($cell)
                    && is_numeric($cell->getValue())
                ) {
                    $excelBirthdate = ExcelDate::excelToDateTimeObject((float) $cell->getValue())->format('Y-m-d');
                }

                $values[] = $value === null ? '' : (string) $value;
            }

            if (
                $rowNumber === 2
                && $skipSecondTemplateRow
                && $this->isNonStudentTemplateRow($values, $fieldColumns)
            ) {
                $state['skipped_rows'][] = $rowNumber;
                $this->addSkippedRowAuditEntry($state, $rowNumber);

                continue;
            }

            if ($this->isBlankRow($values)) {
                continue;
            }

            $recordIndex = count($state['records']);
            $state['records'][] = [
                'source_row' => $rowNumber,
                'values' => $values,
                'hei_name_override' => '',
                'issues' => [],
                'status' => 'NEEDS REVIEW',
            ];
            $sourceHeiName = is_int($districtPartylistColumn)
                ? trim((string) ($values[$districtPartylistColumn] ?? ''))
                : '';

            if ($sourceHeiName !== '' && preg_match('/\p{L}/u', $sourceHeiName) === 1) {
                $sourceHeiNames[$recordIndex] = $sourceHeiName;
            }

            if ($excelBirthdate !== null) {
                $this->setFieldValue(
                    $state,
                    $recordIndex,
                    'birthdate',
                    $excelBirthdate,
                    'Standardized Birthdate to YYYY-MM-DD.',
                );
            }

            foreach ($missingFields as $field) {
                $state['records'][$recordIndex]['values'][] = '';
                $this->addAuditEntry(
                    $state,
                    $recordIndex,
                    self::EDITABLE_FIELDS[$field],
                    '[COLUMN MISSING]',
                    '',
                    'Added a blank required column because it was not found in the source workbook. No student data was invented; enter or verify this value manually.',
                );
            }
        }

        $spreadsheet->disconnectWorksheets();

        if ($state['records'] === []) {
            throw new InvalidArgumentException('No student records were found below the header row.');
        }

        $this->standardize($state);
        $state = $this->applyHeiNameLookup($state, uploadedSourceNames: $sourceHeiNames);
        $state['validation_version'] = self::CURRENT_VALIDATION_VERSION;

        return $state;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<string, int>  $fieldColumns
     */
    private function hasKnownTemplateSignature(array $headers, array $fieldColumns): bool
    {
        $normalizedHeaders = array_map(
            fn (string $header): string => $this->normalizeHeader($header),
            $headers,
        );

        return isset($fieldColumns['student_profile'], $fieldColumns['hei_reference'])
            && in_array('seq', $normalizedHeaders, true)
            && in_array('permanentaddress', $normalizedHeaders, true);
    }

    /**
     * @param  array<string, int>  $fieldColumns
     * @return array<string, int>
     */
    private function mapTemplateSubheaderFields(Worksheet $worksheet, int $rowNumber, int $columnCount, array $fieldColumns): array
    {
        for ($column = 1; $column <= $columnCount; $column++) {
            $coordinate = Coordinate::stringFromColumnIndex($column).$rowNumber;
            $normalized = $this->normalizeHeader(trim((string) $worksheet->getCell($coordinate)->getFormattedValue()));

            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (! isset($fieldColumns[$field]) && in_array($normalized, $aliases, true)) {
                    $fieldColumns[$field] = $column - 1;

                    break;
                }
            }
        }

        return $fieldColumns;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, true>, 2: array<string, string>, 3: array<string, true>}
     */
    private function loadHeiUiiMap(string $repositoryPath): array
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);

        try {
            $spreadsheet = $reader->load($repositoryPath);
        } catch (PhpSpreadsheetException $exception) {
            throw new InvalidArgumentException(
                'The stored HEI repository could not be read. Replace storage/app/private/hei-repository.xlsx with a valid .xlsx file.',
                previous: $exception,
            );
        }

        $worksheet = $spreadsheet->getActiveSheet();
        $columns = $this->findHeiRepositoryColumns($worksheet);

        if ($columns === null) {
            $spreadsheet->disconnectWorksheets();

            throw new InvalidArgumentException('The HEI repository must contain HEI UIID and HEI Name columns in its first 20 rows.');
        }

        $heiUiis = [];
        $ambiguousNames = [];
        $heiNamesByUii = [];
        $normalizedNamesByUii = [];
        $ambiguousUiis = [];

        for ($rowNumber = $columns['header_row'] + 1; $rowNumber <= $worksheet->getHighestDataRow(); $rowNumber++) {
            $uiiCoordinate = Coordinate::stringFromColumnIndex($columns['uii_column'] + 1).$rowNumber;
            $nameCoordinate = Coordinate::stringFromColumnIndex($columns['name_column'] + 1).$rowNumber;
            $repositoryUii = trim((string) $worksheet->getCell($uiiCoordinate)->getFormattedValue());
            $uii = $this->normalizeHeiReference($repositoryUii);
            $name = trim((string) $worksheet->getCell($nameCoordinate)->getFormattedValue());
            $normalizedName = $this->normalizeHeiName($name);

            if ($uii === '' || $name === '' || $normalizedName === '') {
                continue;
            }

            if (! isset($ambiguousUiis[$uii])) {
                if (isset($normalizedNamesByUii[$uii]) && $normalizedNamesByUii[$uii] !== $normalizedName) {
                    unset($normalizedNamesByUii[$uii], $heiNamesByUii[$uii]);
                    $ambiguousUiis[$uii] = true;
                } else {
                    $normalizedNamesByUii[$uii] = $normalizedName;
                    $heiNamesByUii[$uii] ??= $name;
                }
            }

            if (isset($ambiguousNames[$normalizedName])) {
                continue;
            }

            if (! isset($heiUiis[$normalizedName])) {
                $heiUiis[$normalizedName] = $repositoryUii;
            } elseif ($this->normalizeHeiReference($heiUiis[$normalizedName]) !== $uii) {
                unset($heiUiis[$normalizedName]);
                $ambiguousNames[$normalizedName] = true;
            }
        }

        foreach ($heiUiis as $name => $uii) {
            if (isset($ambiguousUiis[$this->normalizeHeiReference($uii)])) {
                unset($heiUiis[$name]);
                $ambiguousNames[$name] = true;
            }
        }

        $spreadsheet->disconnectWorksheets();

        return [$heiUiis, $ambiguousNames, $heiNamesByUii, $ambiguousUiis];
    }

    /**
     * @return array{header_row: int, uii_column: int, name_column: int}|null
     */
    private function findHeiRepositoryColumns(Worksheet $worksheet): ?array
    {
        $lastRow = min(20, $worksheet->getHighestRow());
        $columnCount = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());

        for ($rowNumber = 1; $rowNumber <= $lastRow; $rowNumber++) {
            $uiiColumn = null;
            $nameColumn = null;

            for ($column = 1; $column <= $columnCount; $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column).$rowNumber;
                $header = trim((string) $worksheet->getCell($coordinate)->getFormattedValue());
                $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $header));

                if (in_array($normalized, ['heiuiid', 'heiuuiid', 'heiuui', 'heiuii', 'uiid', 'uii'], true)) {
                    $uiiColumn = $column - 1;
                }

                if (in_array($normalized, ['heiname', 'institutionname', 'schoolname'], true)) {
                    $nameColumn = $column - 1;
                }
            }

            if ($uiiColumn !== null && $nameColumn !== null) {
                return [
                    'header_row' => $rowNumber,
                    'uii_column' => $uiiColumn,
                    'name_column' => $nameColumn,
                ];
            }
        }

        return null;
    }

    private function normalizeHeiReference(string $value): string
    {
        $normalizedValue = strtoupper(trim($value));

        if (preg_match('/^\d+$/', $normalizedValue) === 1) {
            return ltrim($normalizedValue, '0') ?: '0';
        }

        return $normalizedValue;
    }

    private function normalizeHeiName(string $value): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', ' ', trim($value)));
    }

    /**
     * @param  array<int, string>  $values
     * @param  array<string, int>  $fieldColumns
     */
    private function isNonStudentTemplateRow(array $values, array $fieldColumns): bool
    {
        foreach ($fieldColumns as $field => $column) {
            $aliases = self::HEADER_ALIASES[$field] ?? [];
            $value = trim((string) ($values[$column] ?? ''));

            if ($value !== '' && in_array($this->normalizeHeader($value), $aliases, true)) {
                return true;
            }
        }

        foreach (['student_name', 'student_profile'] as $requiredField) {
            if (trim((string) ($values[$fieldColumns[$requiredField] ?? -1] ?? '')) === '') {
                return false;
            }
        }

        foreach ([
            'student_id',
            'philsys_id',
            'lrn',
            'fourps_id',
            'sex',
            'year_level',
            'contact_number',
            'email',
            'birthdate',
            'hei_name',
            'hei_reference',
        ] as $field) {
            if (trim((string) ($values[$fieldColumns[$field] ?? -1] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Restore workbook field columns recognized after a saved session was imported.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function restoreOptionalFieldColumns(array $state): array
    {
        $recoverableFields = [
            'student_name' => self::HEADER_ALIASES['student_name'],
            'student_profile' => self::HEADER_ALIASES['student_profile'],
            'hei_name' => self::HEADER_ALIASES['hei_name'],
            'hei_reference' => self::HEADER_ALIASES['hei_reference'],
            'birthdate' => self::HEADER_ALIASES['birthdate'],
        ];
        $fieldColumns = $state['field_columns'] ?? [];

        foreach ($state['headers'] ?? [] as $column => $header) {
            $headerWithoutNotes = preg_replace('/\([^)]*\)|\[[^\]]*\]/', '', (string) $header);
            $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $headerWithoutNotes ?? (string) $header));

            foreach ($recoverableFields as $field => $aliases) {
                if (! isset($fieldColumns[$field]) && in_array($normalized, $aliases, true)) {
                    $fieldColumns[$field] = $column;
                }
            }
        }

        $state['field_columns'] = $fieldColumns;

        if (! isset($fieldColumns['birthdate'])) {
            $birthdateColumn = count($state['headers']);
            $state['headers'][] = self::EDITABLE_FIELDS['birthdate'];
            $fieldColumns['birthdate'] = $birthdateColumn;

            foreach ($state['records'] as $recordIndex => &$record) {
                $record['values'][$birthdateColumn] = '';
                $this->addAuditEntry(
                    $state,
                    $recordIndex,
                    self::EDITABLE_FIELDS['birthdate'],
                    '[COLUMN MISSING]',
                    '',
                    'Added a blank required Birthdate column because it was not found in the source workbook. No date was invented; enter or verify this value manually.',
                );
            }

            unset($record);
        }

        $state['field_columns'] = $fieldColumns;

        foreach (array_keys($state['records']) as $recordIndex) {
            $currentBirthdate = $this->fieldValue($state['records'][$recordIndex], $state, 'birthdate');
            [$updatedBirthdate, $reason] = $this->standardizeBirthdate($currentBirthdate);

            if ($updatedBirthdate !== $currentBirthdate) {
                $this->setFieldValue($state, $recordIndex, 'birthdate', $updatedBirthdate, $reason);
            }
        }

        return $state;
    }

    /**
     * Fill missing LRNs in saved workbooks with the prescribed zero placeholder.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function standardizeMissingLrn(array $state, bool $refreshIssues = true): array
    {
        if (! isset($state['field_columns']['lrn'])) {
            return $state;
        }

        $changed = false;

        foreach (array_keys($state['records']) as $recordIndex) {
            if (trim($this->fieldValue($state['records'][$recordIndex], $state, 'lrn')) !== '') {
                continue;
            }

            $this->setFieldValue(
                $state,
                $recordIndex,
                'lrn',
                self::LRN_PLACEHOLDER,
                'Entered the prescribed 0 placeholder because no LRN value was present in the source.',
            );
            $changed = true;
        }

        $changed = $this->standardizeDuplicateLrns($state) || $changed;

        if ($refreshIssues && $changed) {
            $this->refreshIssues($state);
        }

        return $state;
    }

    /**
     * Fill blank Sex fields from exact values in the source Student Profile column.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function standardizeMissingSexFromStudentProfile(array $state, bool $refreshIssues = true): array
    {
        $changed = false;

        foreach (array_keys($state['records']) as $recordIndex) {
            $changed = $this->fillSexFromStudentProfile($state, $recordIndex) || $changed;
        }

        if ($changed && $refreshIssues) {
            $this->refreshIssues($state);
        }

        return $state;
    }

    /**
     * Normalize recognized ordinal Year Level labels in saved workbooks.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function standardizeYearLevels(array $state): array
    {
        if (! isset($state['field_columns']['year_level'])) {
            return $state;
        }

        foreach (array_keys($state['records']) as $recordIndex) {
            $currentYearLevel = $this->fieldValue($state['records'][$recordIndex], $state, 'year_level');
            $standardizedYearLevel = $this->standardizeYearLevel($currentYearLevel);

            if ($standardizedYearLevel !== $currentYearLevel) {
                $this->setFieldValue(
                    $state,
                    $recordIndex,
                    'year_level',
                    $standardizedYearLevel,
                    'Standardized an unambiguous Year Level to a single digit.',
                );
            }
        }

        return $state;
    }

    /**
     * Fill missing institution names and UIIDs from source data and exact, unique repository matches.
     *
     * @param  array<string, mixed>  $state
     * @param  array<int, string>  $uploadedSourceNames
     * @return array<string, mixed>
     */
    public function applyHeiNameLookup(
        array $state,
        bool $refresh = false,
        bool $refreshIssues = true,
        array $uploadedSourceNames = [],
    ): array {
        if (! $refresh && ($state['hei_lookup_version'] ?? null) === self::HEI_LOOKUP_VERSION) {
            return $state;
        }

        $restoredSourceUiids = ($state['hei_lookup_version'] ?? null) !== self::HEI_LOOKUP_VERSION
            && $this->restoreHeiUiidsFromOriginal($state);
        $sourceHeiNames = $uploadedSourceNames + $this->loadSourceHeiNamesFromOriginal($state);

        $repositoryPath = Storage::disk('local')->path(self::HEI_REPOSITORY_FILE);
        $repositoryAvailable = is_file($repositoryPath);
        $heiUiids = [];
        $ambiguousNames = [];
        $heiNamesByUii = [];
        $ambiguousUiis = [];

        if ($repositoryAvailable) {
            [$heiUiids, $ambiguousNames, $heiNamesByUii, $ambiguousUiis] = $this->loadHeiUiiMap($repositoryPath);
        }

        $addedNameColumn = false;
        $addedUiidColumn = false;

        $hasNameOverride = collect($state['records'])->contains(
            fn (array $record): bool => trim((string) ($record['hei_name_override'] ?? '')) !== '',
        );

        if (
            ! isset($state['field_columns']['hei_name'])
            && (isset($state['field_columns']['hei_reference']) || $hasNameOverride || $sourceHeiNames !== [])
        ) {
            $nameColumn = count($state['headers']);
            $state['headers'][] = self::EDITABLE_FIELDS['hei_name'];
            $state['field_columns']['hei_name'] = $nameColumn;

            foreach ($state['records'] as &$record) {
                $record['values'][] = (string) ($record['hei_name_override'] ?? '');
                $record['hei_name_override'] = '';
            }

            unset($record);
            $addedNameColumn = true;
        }

        if ($repositoryAvailable && isset($state['field_columns']['hei_name']) && ! isset($state['field_columns']['hei_reference'])) {
            $uiidColumn = count($state['headers']);
            $state['headers'][] = 'HEI UIID';
            $state['field_columns']['hei_reference'] = $uiidColumn;

            foreach (array_keys($state['records']) as $recordIndex) {
                $state['records'][$recordIndex]['values'][] = '';
                $this->addAuditEntry(
                    $state,
                    $recordIndex,
                    'HEI UIID',
                    '[COLUMN MISSING]',
                    '',
                    'Added an HEI UIID column because the source workbook contained institution names but no UIID column.',
                );
            }

            $addedUiidColumn = true;
        }

        $matchedUiidRecords = 0;
        $unmatchedUiidRecords = 0;
        $ambiguousUiidRecords = 0;
        $matchedNameRecords = 0;
        $sourceNameRecords = 0;
        $unmatchedNameRecords = 0;
        $ambiguousNameRecords = 0;
        $changed = $addedNameColumn || $addedUiidColumn || $restoredSourceUiids;

        if (isset($state['field_columns']['hei_name'])) {
            foreach (array_keys($state['records']) as $recordIndex) {
                $uiid = isset($state['field_columns']['hei_reference'])
                    ? $this->normalizeHeiReference($this->fieldValue($state['records'][$recordIndex], $state, 'hei_reference'))
                    : '';

                if ($uiid !== '') {
                    if (trim($this->fieldValue($state['records'][$recordIndex], $state, 'hei_name')) !== '') {
                        continue;
                    }

                    if ($repositoryAvailable && isset($heiNamesByUii[$uiid])) {
                        $this->setFieldValue(
                            $state,
                            $recordIndex,
                            'hei_name',
                            $heiNamesByUii[$uiid],
                            'Filled HEI / Institution from an exact, unique UIID match in the provided HEI repository workbook.',
                            'HEI / Institution',
                        );
                        $matchedNameRecords++;
                        $changed = true;
                    } elseif (isset($sourceHeiNames[$recordIndex])) {
                        $this->setFieldValue(
                            $state,
                            $recordIndex,
                            'hei_name',
                            $sourceHeiNames[$recordIndex],
                            'Restored HEI / Institution from the original workbook District/Partylist column.',
                            'HEI / Institution',
                        );
                        $sourceNameRecords++;
                        $changed = true;
                    } elseif ($repositoryAvailable && isset($ambiguousUiis[$uiid])) {
                        $ambiguousNameRecords++;
                    } elseif ($repositoryAvailable) {
                        $unmatchedNameRecords++;
                    }

                    continue;
                }

                $name = trim($this->fieldValue($state['records'][$recordIndex], $state, 'hei_name'));

                if ($name === '' && isset($sourceHeiNames[$recordIndex])) {
                    $name = $sourceHeiNames[$recordIndex];
                    $this->setFieldValue(
                        $state,
                        $recordIndex,
                        'hei_name',
                        $name,
                        'Restored HEI / Institution from the original workbook District/Partylist column.',
                        'HEI / Institution',
                    );
                    $sourceNameRecords++;
                    $changed = true;
                }

                if ($name === '') {
                    continue;
                }

                if (! $repositoryAvailable) {
                    continue;
                }

                $normalizedName = $this->normalizeHeiName($name);

                if (isset($ambiguousNames[$normalizedName])) {
                    $ambiguousUiidRecords++;

                    continue;
                }

                if (! isset($heiUiids[$normalizedName])) {
                    $unmatchedUiidRecords++;

                    continue;
                }

                $this->setFieldValue(
                    $state,
                    $recordIndex,
                    'hei_reference',
                    $heiUiids[$normalizedName],
                    'Filled blank HEI UIID from an exact, unique institution-name match in the provided HEI repository workbook.',
                    'HEI UIID',
                );
                $matchedUiidRecords++;
                $changed = true;
            }
        }

        $state['hei_lookup'] = [
            'available' => $repositoryAvailable,
            'matched_uiid_records' => $matchedUiidRecords,
            'unmatched_uiid_records' => $unmatchedUiidRecords,
            'ambiguous_uiid_records' => $ambiguousUiidRecords,
            'matched_name_records' => $matchedNameRecords,
            'source_name_records' => $sourceNameRecords,
            'unmatched_name_records' => $unmatchedNameRecords,
            'ambiguous_name_records' => $ambiguousNameRecords,
        ];
        $state['hei_lookup_applied'] = $repositoryAvailable;
        $state['hei_lookup_version'] = self::HEI_LOOKUP_VERSION;

        if ($changed && $refreshIssues) {
            $this->refreshIssues($state);
        }

        return $state;
    }

    /**
     * Restore source HEI UIIDs that an earlier lookup version cleared from saved state.
     *
     * @param  array<string, mixed>  $state
     */
    private function restoreHeiUiidsFromOriginal(array &$state): bool
    {
        $column = $state['field_columns']['hei_reference'] ?? null;
        $sourceColumnCount = (int) ($state['source_column_count'] ?? 0);
        $jobId = (string) ($state['job_id'] ?? '');

        if (! is_int($column) || $column < 0 || $column >= $sourceColumnCount || $jobId === '') {
            return false;
        }

        $sourcePath = Storage::disk('local')->path('workbooks/'.$jobId.'/original.xlsx');

        if (! is_file($sourcePath)) {
            return false;
        }

        $reader = IOFactory::createReader('Xlsx');
        $spreadsheet = $reader->load($sourcePath);
        $sourceSheetIndex = (int) ($state['source_sheet_index'] ?? 0);

        if ($sourceSheetIndex < 0 || $sourceSheetIndex >= $spreadsheet->getSheetCount()) {
            $spreadsheet->disconnectWorksheets();

            throw new DomainException('The original worksheet for HEI UIID recovery is unavailable.');
        }

        $worksheet = $spreadsheet->getSheet($sourceSheetIndex);
        $headerRow = max(1, (int) ($state['source_header_row'] ?? 1));
        $changed = false;

        foreach (array_keys($state['records']) as $recordIndex) {
            $sourceRow = (int) ($state['records'][$recordIndex]['source_row'] ?? 0);

            if (
                $sourceRow <= $headerRow
                || trim($this->fieldValue($state['records'][$recordIndex], $state, 'hei_reference')) !== ''
            ) {
                continue;
            }

            $coordinate = Coordinate::stringFromColumnIndex($column + 1).$sourceRow;
            $sourceUiid = trim((string) $worksheet->getCell($coordinate)->getFormattedValue());

            if ($sourceUiid === '') {
                continue;
            }

            $this->setFieldValue(
                $state,
                $recordIndex,
                'hei_reference',
                $sourceUiid,
                'Restored HEI UIID from the original uploaded workbook after a previous lookup removed the source value.',
                'HEI UIID',
            );
            $changed = true;
        }

        $spreadsheet->disconnectWorksheets();

        return $changed;
    }

    /**
     * Read school names from the original workbook's District/Partylist column.
     *
     * @param  array<string, mixed>  $state
     * @return array<int, string>
     */
    private function loadSourceHeiNamesFromOriginal(array $state): array
    {
        $jobId = (string) ($state['job_id'] ?? '');

        if ($jobId === '') {
            return [];
        }

        $sourcePath = Storage::disk('local')->path('workbooks/'.$jobId.'/original.xlsx');

        if (! is_file($sourcePath)) {
            return [];
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($sourcePath);
        $sourceSheetIndex = (int) ($state['source_sheet_index'] ?? 0);

        if ($sourceSheetIndex < 0 || $sourceSheetIndex >= $spreadsheet->getSheetCount()) {
            $spreadsheet->disconnectWorksheets();

            throw new DomainException('The original worksheet for HEI / Institution recovery is unavailable.');
        }

        $worksheet = $spreadsheet->getSheet($sourceSheetIndex);
        $headerRow = max(1, (int) ($state['source_header_row'] ?? 1));
        $columnCount = min(
            (int) ($state['source_column_count'] ?? 0),
            Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()),
        );
        $sourceNameColumn = null;

        for ($column = 1; $column <= $columnCount; $column++) {
            $coordinate = Coordinate::stringFromColumnIndex($column).$headerRow;

            if ($this->normalizeHeader((string) $worksheet->getCell($coordinate)->getFormattedValue()) === 'districtpartylist') {
                $sourceNameColumn = $column;

                break;
            }
        }

        if ($sourceNameColumn === null) {
            $spreadsheet->disconnectWorksheets();

            return [];
        }

        $sourceNames = [];

        foreach (array_keys($state['records']) as $recordIndex) {
            $sourceRow = (int) ($state['records'][$recordIndex]['source_row'] ?? 0);

            if ($sourceRow <= $headerRow) {
                continue;
            }

            $coordinate = Coordinate::stringFromColumnIndex($sourceNameColumn).$sourceRow;
            $name = trim((string) $worksheet->getCell($coordinate)->getFormattedValue());

            if ($name !== '' && preg_match('/\p{L}/u', $name) === 1) {
                $sourceNames[$recordIndex] = $name;
            }
        }

        $spreadsheet->disconnectWorksheets();

        return $sourceNames;
    }

    /**
     * Apply reviewer edits to selected records and recalculate validation results.
     *
     * @param  array<string, mixed>  $state
     * @param  array<int|string, array<string, mixed>>  $submittedRows
     * @return array<string, mixed>
     */
    public function applyReview(array $state, array $submittedRows): array
    {
        foreach ($submittedRows as $recordIndex => $submittedRow) {
            $recordIndex = filter_var($recordIndex, FILTER_VALIDATE_INT);

            if ($recordIndex === false || ! isset($state['records'][$recordIndex]) || ! is_array($submittedRow)) {
                continue;
            }

            foreach (self::EDITABLE_FIELDS as $field => $label) {
                if (! array_key_exists($field, $submittedRow) || ($field !== 'hei_name' && ! isset($state['field_columns'][$field]))) {
                    continue;
                }

                $value = $submittedRow[$field];

                if (! is_string($value)) {
                    continue;
                }

                $this->recordManualChange($state, $recordIndex, $field, $value, $label);
            }
        }

        $this->standardize($state);
        $state = $this->applyHeiNameLookup($state, true);

        return $state;
    }

    /**
     * Recalculate all validation results without modifying values.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function revalidate(array $state): array
    {
        $this->refreshIssues($state);

        return $state;
    }

    /**
     * Summarize the current validation state for the review screen.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, int>
     */
    public function summary(array $state): array
    {
        $summary = [
            'records' => count($state['records']),
            'validated' => 0,
            'needs_review' => 0,
            'issues' => 0,
            'lrn_placeholders' => 0,
            'contact_placeholders' => 0,
            'email_placeholders' => 0,
            'changes' => count($state['audit']),
        ];

        foreach ($state['records'] as $record) {
            if ($record['issues'] === []) {
                $summary['validated']++;
            } else {
                $summary['needs_review']++;
                $summary['issues'] += count($record['issues']);
            }

            if ($this->fieldValue($record, $state, 'contact_number') === self::CONTACT_PLACEHOLDER) {
                $summary['contact_placeholders']++;
            }

            if ($this->fieldValue($record, $state, 'lrn') === self::LRN_PLACEHOLDER) {
                $summary['lrn_placeholders']++;
            }

            if ($this->fieldValue($record, $state, 'email') === self::EMAIL_PLACEHOLDER) {
                $summary['email_placeholders']++;
            }
        }

        return $summary;
    }

    /**
     * Return the complete name when a source workbook splits it across adjacent blank-header columns.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $state
     */
    public function studentDisplayName(array $record, array $state): string
    {
        $nameColumn = $state['field_columns']['student_name'] ?? null;

        if (! is_int($nameColumn)) {
            return '';
        }

        $nameParts = [];

        for ($column = $nameColumn; $column < count($state['headers']); $column++) {
            if ($column > $nameColumn && trim((string) ($state['headers'][$column] ?? '')) !== '') {
                break;
            }

            $part = trim((string) ($record['values'][$column] ?? ''));

            if ($part !== '') {
                $nameParts[] = $part;
            }
        }

        return implode(' ', $nameParts);
    }

    /**
     * Generate the final workbook with a master list, audit log, and validation summary.
     *
     * @param  array<string, mixed>  $state
     */
    public function export(array $state, string $path): void
    {
        $state = $this->revalidate($state);

        if ($this->summary($state)['needs_review'] > 0) {
            throw new DomainException('The workbook still has unresolved validation issues and cannot be exported.');
        }

        $jobId = (string) ($state['job_id'] ?? '');
        $sourcePath = Storage::disk('local')->path('workbooks/'.$jobId.'/original.xlsx');

        if ($jobId === '' || ! is_file($sourcePath)) {
            throw new DomainException('The original workbook is unavailable, so its layout cannot be preserved.');
        }

        $reader = IOFactory::createReader('Xlsx');
        $spreadsheet = $reader->load($sourcePath);
        $sourceSheetIndex = (int) ($state['source_sheet_index'] ?? 0);

        if ($sourceSheetIndex < 0 || $sourceSheetIndex >= $spreadsheet->getSheetCount()) {
            $spreadsheet->disconnectWorksheets();

            throw new DomainException('The original worksheet for this masterlist is unavailable.');
        }

        $masterList = $spreadsheet->getSheet($sourceSheetIndex);
        $detectedSourceColumnCount = Coordinate::columnIndexFromString($masterList->getHighestDataColumn());
        $headerRow = array_key_exists('source_header_row', $state)
            ? max(1, (int) $state['source_header_row'])
            : $this->findHeader($masterList, $detectedSourceColumnCount)['row_number'];
        $sourceColumnCount = array_key_exists('source_column_count', $state)
            ? max(0, (int) $state['source_column_count'])
            : $detectedSourceColumnCount;
        for ($column = $sourceColumnCount; $column < count($state['headers']); $column++) {
            $this->writeStringCell($masterList, $headerRow, $column, (string) $state['headers'][$column]);
        }

        $fieldsToWrite = array_keys(self::EDITABLE_FIELDS);
        $fieldsToWrite[] = 'hei_reference';

        foreach ($state['records'] as $record) {
            $sourceRow = (int) ($record['source_row'] ?? 0);

            if ($sourceRow <= $headerRow) {
                continue;
            }

            foreach ($fieldsToWrite as $field) {
                $column = $state['field_columns'][$field] ?? null;

                if (! is_int($column) || ! array_key_exists($column, $record['values'])) {
                    continue;
                }

                $this->writeStringCell($masterList, $sourceRow, $column, (string) $record['values'][$column]);
            }
        }

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
    }

    /**
     * @return array{row_number: int, headers: array<int, string>, field_columns: array<string, int>}
     */
    private function findHeader(Worksheet $worksheet, int $columnCount): array
    {
        $best = null;
        $lastRow = min(20, $worksheet->getHighestRow());

        for ($rowNumber = 1; $rowNumber <= $lastRow; $rowNumber++) {
            $headers = [];
            $fieldColumns = [];
            $duplicateFields = [];

            for ($column = 1; $column <= $columnCount; $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column).$rowNumber;
                $header = trim((string) $worksheet->getCell($coordinate)->getFormattedValue());
                $headers[] = $header;
                $normalized = $this->normalizeHeader($header);

                foreach (self::HEADER_ALIASES as $field => $aliases) {
                    if (! in_array($normalized, $aliases, true)) {
                        continue;
                    }

                    if (isset($fieldColumns[$field])) {
                        $duplicateFields[] = self::EDITABLE_FIELDS[$field] ?? match ($field) {
                            'hei_reference' => 'HEI UIID reference',
                            'student_profile' => 'Student Profile',
                            default => ucfirst(str_replace('_', ' ', $field)),
                        };
                    } else {
                        $fieldColumns[$field] = $column - 1;
                    }

                    break;
                }
            }

            if ($best === null || count($fieldColumns) > count($best['field_columns'])) {
                $best = [
                    'row_number' => $rowNumber,
                    'headers' => $headers,
                    'field_columns' => $fieldColumns,
                    'duplicate_fields' => $duplicateFields,
                ];
            }
        }

        if ($best === null || $best['field_columns'] === []) {
            throw new InvalidArgumentException('Could not find a recognizable header row in the first 20 rows.');
        }

        if ($best['duplicate_fields'] !== []) {
            throw new InvalidArgumentException('The header row contains duplicate columns for: '.implode(', ', array_unique($best['duplicate_fields'])).'.');
        }

        return $best;
    }

    private function normalizeHeader(string $header): string
    {
        $headerWithoutNotes = preg_replace('/\([^)]*\)|\[[^\]]*\]/', '', $header);

        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $headerWithoutNotes ?? $header));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function standardize(array &$state, ?array $recordIndices = null): void
    {
        $recordIndexes = $recordIndices ?? array_keys($state['records']);
        foreach ($recordIndexes as $recordIndex) {
            foreach ([
                'student_id' => fn (string $value): array => [trim($value), 'Removed surrounding whitespace from Student ID.'],
                'lrn' => fn (string $value): array => trim($value) === ''
                    ? [self::LRN_PLACEHOLDER, 'Entered the prescribed 0 placeholder because no LRN value was present in the source.']
                    : [$value, ''],
                'philsys_id' => fn (string $value): array => [$this->standardizePhilsysId($value), 'Standardized PhilSys ID hyphen placement.'],
                'fourps_id' => fn (string $value): array => [$this->standardizeFourPsId($value), "Standardized 4P's ID hyphen placement."],
                'sex' => fn (string $value): array => $this->standardizeSex($value),
                'birthdate' => fn (string $value): array => $this->standardizeBirthdate($value),
                'year_level' => fn (string $value): array => [$this->standardizeYearLevel($value), 'Standardized an unambiguous Year Level to a single digit.'],
                'contact_number' => fn (string $value): array => trim($value) === ''
                    ? [self::CONTACT_PLACEHOLDER, 'Entered the prescribed placeholder because Contact Number is unavailable.']
                    : $this->standardizeContactNumber($value),
                'email' => fn (string $value): array => trim($value) === ''
                    ? [self::EMAIL_PLACEHOLDER, 'Entered the prescribed placeholder because Email is unavailable.']
                    : [strtolower((string) preg_replace('/\s+/', '', trim($value))), 'Trimmed spaces and converted Email to lowercase.'],
            ] as $field => $standardizer) {
                if (! isset($state['field_columns'][$field])) {
                    continue;
                }

                $current = $this->fieldValue($state['records'][$recordIndex], $state, $field);
                [$updated, $reason] = $standardizer($current);

                if ($updated !== $current) {
                    $this->setFieldValue($state, $recordIndex, $field, $updated, $reason);
                }
            }

            $this->fillSexFromStudentProfile($state, $recordIndex);
        }

        $this->standardizeDuplicateLrns($state);
        $this->refreshIssues($state);
    }

    /**
     * Keep the first LRN and replace later exact duplicates with the prescribed zero placeholder.
     *
     * @param  array<string, mixed>  $state
     */
    private function standardizeDuplicateLrns(array &$state): bool
    {
        if (! isset($state['field_columns']['lrn'])) {
            return false;
        }

        $seen = [];
        $changed = false;

        foreach (array_keys($state['records']) as $recordIndex) {
            $lrn = $this->fieldValue($state['records'][$recordIndex], $state, 'lrn');

            if ($lrn === '' || $lrn === self::LRN_PLACEHOLDER) {
                continue;
            }

            $key = 'lrn:'.$lrn;

            if (! isset($seen[$key])) {
                $seen[$key] = true;

                continue;
            }

            $this->setFieldValue(
                $state,
                $recordIndex,
                'lrn',
                self::LRN_PLACEHOLDER,
                'Replaced a later duplicate LRN with the prescribed 0 placeholder while preserving the first occurrence.',
            );
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function refreshIssues(array &$state): void
    {
        $recordsByStudentId = [];

        foreach ($state['records'] as $recordIndex => $record) {
            $studentId = $this->fieldValue($record, $state, 'student_id');

            if ($studentId !== '') {
                $recordsByStudentId[$studentId][] = $recordIndex;
            }
        }

        foreach ($state['records'] as $recordIndex => &$record) {
            $record['issues'] = [];
            $studentId = $this->fieldValue($record, $state, 'student_id');
            $lrn = $this->fieldValue($record, $state, 'lrn');
            $sex = $this->fieldValue($record, $state, 'sex');
            $birthdate = $this->fieldValue($record, $state, 'birthdate');
            $yearLevel = $this->fieldValue($record, $state, 'year_level');
            $contactNumber = $this->fieldValue($record, $state, 'contact_number');
            $email = $this->fieldValue($record, $state, 'email');

            if ($studentId === '') {
                $this->addIssue($record, 'student_id', 'required', 'MISSING – REQUIRED: Student ID No.');
            }

            if ($lrn === '') {
                $this->addIssue($record, 'lrn', 'required', 'MISSING – REQUIRED: LRN.');
            } elseif ($lrn !== self::LRN_PLACEHOLDER && ! preg_match('/^\d{12}$/D', $lrn)) {
                $this->addIssue($record, 'lrn', 'invalid', 'LRN must contain exactly 12 numeric digits with no spaces or hyphens.');
            }

            if (! in_array($sex, ['MALE', 'FEMALE'], true)) {
                $profile = strtoupper(trim($this->fieldValue($record, $state, 'student_profile')));
                $ambiguousProfile = $sex === ''
                    && $profile !== ''
                    && ! in_array($profile, ['MALE', 'FEMALE'], true)
                    && preg_match('/\b(?:MALE|FEMALE)\b/', $profile) === 1;
                $message = $sex === ''
                    ? ($ambiguousProfile
                        ? 'MISSING – REQUIRED: Sex. Student Profile is ambiguous; verify the source manually.'
                        : 'MISSING – REQUIRED: Sex.')
                    : 'Sex must be MALE or FEMALE; verify ambiguous values manually.';
                $this->addIssue($record, 'sex', 'invalid', $message);
            }

            if ($birthdate === '') {
                $this->addIssue($record, 'birthdate', 'required', 'MISSING – REQUIRED: Birthdate.');
            } elseif (! $this->isValidBirthdate($birthdate)) {
                $this->addIssue($record, 'birthdate', 'invalid', 'Birthdate must be a valid calendar date in YYYY-MM-DD format.');
            }

            if (! in_array($yearLevel, ['1', '2', '3', '4', '5', '6'], true)) {
                $message = $yearLevel === '' ? 'MISSING – REQUIRED: Year Level.' : 'Year Level must be a single digit from 1 to 6.';
                $this->addIssue($record, 'year_level', 'invalid', $message);
            }

            if (! $this->isValidOptionalId($this->fieldValue($record, $state, 'philsys_id'), 16, 'philsys_id')) {
                $this->addIssue($record, 'philsys_id', 'invalid', 'PhilSys ID is incomplete or contains invalid characters; verify it manually.');
            }

            if (! $this->isValidOptionalId($this->fieldValue($record, $state, 'fourps_id'), 16, 'fourps_id')) {
                $this->addIssue($record, 'fourps_id', 'invalid', "4P's ID is incomplete or contains invalid characters; verify it manually.");
            }

            if ($contactNumber === '') {
                $this->addIssue($record, 'contact_number', 'required', 'MISSING – REQUIRED: Contact Number.');
            } elseif ($contactNumber !== self::CONTACT_PLACEHOLDER && ! preg_match('/^9\d{9}$/D', $contactNumber)) {
                $this->addIssue($record, 'contact_number', 'invalid', 'Contact Number must be one 10-digit mobile number starting with 9, or the prescribed placeholder.');
            }

            if ($email === '') {
                $this->addIssue($record, 'email', 'required', 'MISSING – REQUIRED: Email.');
            } elseif (
                $email !== self::EMAIL_PLACEHOLDER
                && filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false
            ) {
                $this->addIssue($record, 'email', 'invalid', 'Email is not in a valid email format.');
            }

            if (count($recordsByStudentId[$studentId] ?? []) > 1) {
                $support = $this->duplicateContactContext($state, $recordIndex, $recordsByStudentId[$studentId]);
                $this->addIssue($record, 'student_id', 'duplicate', 'Duplicate Student ID No.; manual verification required. '.$support);
            }

            $record['status'] = $record['issues'] === [] ? 'FULLY VALIDATED' : 'NEEDS REVIEW';
        }

        unset($record);
    }

    private function standardizePhilsysId(string $value): string
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('/^[\d\s-]+$/D', $value)) {
            return $value;
        }

        $digits = preg_replace('/[\s-]/', '', $value);

        if (! is_string($digits) || strlen($digits) !== 16) {
            return $value;
        }

        return implode('-', str_split($digits, 4));
    }

    private function standardizeFourPsId(string $value): string
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('/^[\d\s-]+$/D', $value)) {
            return $value;
        }

        $digits = preg_replace('/[\s-]/', '', $value);

        if (! is_string($digits) || strlen($digits) !== 16) {
            return $value;
        }

        return substr($digits, 0, 8).'-'.substr($digits, 8, 1).'-'.substr($digits, 9);
    }

    private function standardizeYearLevel(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(?:year\s*)?([1-6])(?:st|nd|rd|th)?(?:\s*(?:year|yr)\.?)?$/iD', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function standardizeBirthdate(string $value): array
    {
        if ($value === '') {
            return ['', ''];
        }

        $value = trim($value);

        if ($value === '') {
            return ['', 'Trimmed surrounding whitespace from Birthdate.'];
        }

        if ($this->isValidBirthdate($value)) {
            return [$value, ''];
        }

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/D', $value, $matches) === 1) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
            $day = (int) $matches[3];
        } elseif (preg_match('/^(\d{1,2})([\/.-])(\d{1,2})\2(\d{4})$/D', $value, $matches) === 1) {
            $first = (int) $matches[1];
            $second = (int) $matches[3];
            $year = (int) $matches[4];

            if ($first > 12 && $second <= 12) {
                $day = $first;
                $month = $second;
            } elseif ($second > 12 && $first <= 12) {
                $month = $first;
                $day = $second;
            } elseif ($first === $second && $first >= 1 && $first <= 12) {
                $month = $first;
                $day = $second;
            } else {
                return [$value, ''];
            }
        } else {
            return [$value, ''];
        }

        if (! checkdate($month, $day, $year)) {
            return [$value, ''];
        }

        return [
            sprintf('%04d-%02d-%02d', $year, $month, $day),
            'Standardized Birthdate to YYYY-MM-DD.',
        ];
    }

    private function isValidBirthdate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function standardizeSex(string $value): array
    {
        $value = strtoupper(trim($value));

        if ($value === 'M') {
            return ['MALE', 'Expanded single-letter Sex value to MALE.'];
        }

        if ($value === 'F') {
            return ['FEMALE', 'Expanded single-letter Sex value to FEMALE.'];
        }

        return [$value, 'Converted Sex value to uppercase.'];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function fillSexFromStudentProfile(array &$state, int $recordIndex): bool
    {
        if (
            ! isset($state['field_columns']['sex'], $state['field_columns']['student_profile'])
            || $this->fieldValue($state['records'][$recordIndex], $state, 'sex') !== ''
        ) {
            return false;
        }

        $profile = strtoupper(trim($this->fieldValue($state['records'][$recordIndex], $state, 'student_profile')));

        if (! in_array($profile, ['MALE', 'FEMALE'], true)) {
            return false;
        }

        $this->setFieldValue(
            $state,
            $recordIndex,
            'sex',
            $profile,
            "Filled the blank Sex field from an exact MALE or FEMALE value in Student Profile; did not infer from the student's name.",
        );

        return true;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function standardizeContactNumber(string $value): array
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('/^[\d\s()+.\-]+$/D', $value)) {
            return [$value, 'Removed Contact Number formatting characters.'];
        }

        $digits = preg_replace('/\D/', '', $value);

        if (! is_string($digits)) {
            return [$value, 'Removed Contact Number formatting characters.'];
        }

        if (preg_match('/^09\d{9}$/D', $digits)) {
            return [
                substr($digits, 1),
                'Standardized 11-digit Contact Number to the required 10-digit format by removing the leading 0.',
            ];
        }

        return [$digits, 'Removed Contact Number formatting characters.'];
    }

    private function isValidOptionalId(string $value, int $digitCount, string $field): bool
    {
        if ($value === '') {
            return true;
        }

        if (! preg_match('/^[\d\s-]+$/D', $value)) {
            return false;
        }

        $digits = preg_replace('/[\s-]/', '', $value);

        if (! is_string($digits) || strlen($digits) !== $digitCount) {
            return false;
        }

        if ($field === 'philsys_id') {
            return preg_match('/^\d{4}-\d{4}-\d{4}-\d{4}$/D', $value) === 1;
        }

        return preg_match('/^\d{8}-\d-\d{7}$/D', $value) === 1;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, int>  $matchingRecordIndexes
     */
    private function duplicateContactContext(array $state, int $recordIndex, array $matchingRecordIndexes): string
    {
        $record = $state['records'][$recordIndex];
        $contact = $this->fieldValue($record, $state, 'contact_number');
        $sameContacts = [];
        $differentContacts = [];

        foreach ($matchingRecordIndexes as $otherIndex) {
            if ($otherIndex === $recordIndex) {
                continue;
            }

            $otherRecord = $state['records'][$otherIndex];
            $otherContact = $this->fieldValue($otherRecord, $state, 'contact_number');
            $rowLabel = 'row '.$otherRecord['source_row'];

            if ($contact !== '' && $contact !== self::CONTACT_PLACEHOLDER && $contact === $otherContact) {
                $sameContacts[] = $rowLabel;
            } else {
                $differentContacts[] = $rowLabel;
            }
        }

        $context = [];

        if ($sameContacts !== []) {
            $context[] = 'Contact Number matches the duplicate record(s) in '.implode(', ', $sameContacts).'.';
        }

        if ($differentContacts !== []) {
            $context[] = 'Contact Number differs from or is unavailable for the duplicate record(s) in '.implode(', ', $differentContacts).'.';
        }

        return implode(' ', $context);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function recordManualChange(array &$state, int $recordIndex, string $field, string $value, string $label): void
    {
        $current = $this->fieldValue($state['records'][$recordIndex], $state, $field);

        if ($field === 'hei_name' && ! isset($state['field_columns'][$field])) {
            $current = $state['records'][$recordIndex]['hei_name_override'];

            if ($current === $value) {
                return;
            }

            $state['records'][$recordIndex]['hei_name_override'] = $value;
            $this->addAuditEntry($state, $recordIndex, $label.' (verification only)', $current, $value, 'Manually edited during review.');

            return;
        }

        if ($current === $value) {
            return;
        }

        $reason = $field === 'lrn' && trim($value) === self::LRN_PLACEHOLDER
            ? 'Reviewer used the prescribed 0 LRN placeholder.'
            : 'Manually edited during review.';

        $this->setFieldValue($state, $recordIndex, $field, $value, $reason, $label);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function setFieldValue(array &$state, int $recordIndex, string $field, string $value, string $reason, ?string $label = null): void
    {
        $column = $state['field_columns'][$field];
        $original = $state['records'][$recordIndex]['values'][$column];

        if ($original === $value) {
            return;
        }

        $this->addAuditEntry($state, $recordIndex, $label ?? self::EDITABLE_FIELDS[$field], $original, $value, $reason);
        $state['records'][$recordIndex]['values'][$column] = $value;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function addAuditEntry(array &$state, int $recordIndex, string $columnName, string $original, string $updated, string $reason): void
    {
        $record = $state['records'][$recordIndex];
        $state['audit'][] = [
            'student_id' => $this->fieldValue($record, $state, 'student_id'),
            'student_name' => $this->studentDisplayName($record, $state),
            'column_name' => $columnName,
            'original_value' => $original,
            'updated_value' => $updated,
            'reason' => $reason,
            'date_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function addSkippedRowAuditEntry(array &$state, int $sourceRow): void
    {
        $state['audit'][] = [
            'student_id' => '',
            'student_name' => '',
            'column_name' => 'Source Row',
            'original_value' => (string) $sourceRow,
            'updated_value' => 'Skipped',
            'reason' => 'Skipped a non-student preamble row before the first student record; the original workbook remains unchanged.',
            'date_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $state
     */
    private function fieldValue(array $record, array $state, string $field): string
    {
        if (! isset($state['field_columns'][$field])) {
            return $field === 'hei_name' ? (string) ($record['hei_name_override'] ?? '') : '';
        }

        return (string) ($record['values'][$state['field_columns'][$field]] ?? '');
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function addIssue(array &$record, string $field, string $code, string $message): void
    {
        $record['issues'][] = compact('field', 'code', 'message');
    }

    private function writeStringCell(Worksheet $worksheet, int $rowNumber, int $columnIndex, string $value): void
    {
        $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).$rowNumber;
        $worksheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
    }

    /**
     * @param  array<int, string>  $values
     */
    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }
}
