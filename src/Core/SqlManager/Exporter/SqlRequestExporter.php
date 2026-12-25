<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\SqlManager\Exporter;

use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\SqlRequestExecutionResult;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\SqlRequestSettings;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\ValueObject\SqlRequestId;
use PrestaShop\PrestaShop\Core\Encoding\CharsetEncoding;
use PrestaShop\PrestaShop\Core\Export\Data\ExportableData;
use PrestaShop\PrestaShop\Core\Export\FileWriter\FileWriterInterface;
use SplFileInfo;

/**
 * Class SqlRequestExporter exports SqlRequest query execution result into CSV file under export directory.
 */
final class SqlRequestExporter implements SqlRequestExporterInterface
{
    private FileWriterInterface $csvFileWriter;
    private ConfigurationInterface $configuration;

    /**
     * @param FileWriterInterface $csvFileWriter
     * @param ConfigurationInterface $configuration
     */
    public function __construct(FileWriterInterface $csvFileWriter, ConfigurationInterface $configuration)
    {
        $this->csvFileWriter = $csvFileWriter;
        $this->configuration = $configuration;
    }

    /**
     * {@inheritdoc}
     */
    public function exportToFile(SqlRequestId $sqlRequestId, SqlRequestExecutionResult $result): SplFileInfo
    {
        $columns = $result->getColumns();
        $rows = $result->getRows();

        if ($this->isIso88591Encoding()) {
            $columns = $this->convertToIso88591($columns);
            $rows = array_map(fn (array $row): array => $this->convertToIso88591($row), $rows);
        }

        $exportData = new ExportableData(
            $columns,
            $rows
        );

        $exportFileName = sprintf('request_sql_%s.csv', $sqlRequestId->getValue());

        return $this->csvFileWriter->write(
            $exportFileName,
            $exportData,
            $this->configuration->get(SqlRequestSettings::FILE_SEPARATOR)
        );
    }

    /**
     * File encodings are saved as integer values in database, see
     * SaveSqlRequestSettingsHandler: 1 is UTF-8, 2 is ISO-8859-1.
     * Anything else falls back to UTF-8, like GetSqlRequestSettingsHandler.
     */
    private function isIso88591Encoding(): bool
    {
        return 2 === (int) $this->configuration->get(SqlRequestSettings::FILE_ENCODING);
    }

    /**
     * Query results are UTF-8 strings. When ISO-8859-1 is configured the
     * file content must be converted too, not only the response charset:
     * characters ISO-8859-1 cannot represent become '?'. Non-string values
     * (numbers, null) are left untouched.
     */
    private function convertToIso88591(array $values): array
    {
        return array_map(
            static fn ($value) => is_string($value)
                ? mb_convert_encoding($value, CharsetEncoding::ISO_8859_1, CharsetEncoding::UTF_8)
                : $value,
            $values
        );
    }
}
