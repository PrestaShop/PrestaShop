<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context;

use Context;
use Employee as LegacyEmployee;
use PrestaShop\PrestaShop\Core\Context\Employee;
use Tests\Resources\Context\EmployeeContextDecorator;

/**
 * Class EmployeeFeatureContext
 */
class EmployeeFeatureContext extends AbstractPrestaShopFeatureContext
{
    /**
     * @Given I am logged in as :employeeEmail employee
     */
    public function logsInBackOffice($employeeEmail)
    {
        // getByEmail does not load the shops associated to the employee, the constructor does
        $legacyEmployee = new LegacyEmployee((int) (new LegacyEmployee())->getByEmail($employeeEmail)->id);

        Context::getContext()->employee = $legacyEmployee;

        /** @var EmployeeContextDecorator $employeeContext */
        $employeeContext = CommonFeatureContext::getContainer()->get(EmployeeContextDecorator::class);
        $employeeContext->setOverriddenEmployee(new Employee(
            id: (int) $legacyEmployee->id,
            profileId: (int) $legacyEmployee->id_profile,
            languageId: (int) $legacyEmployee->id_lang,
            firstName: $legacyEmployee->firstname,
            lastName: $legacyEmployee->lastname,
            email: $legacyEmployee->email,
            password: $legacyEmployee->passwd,
            imageUrl: $legacyEmployee->getImage(),
            defaultTabId: (int) $legacyEmployee->default_tab,
            defaultShopId: (int) $legacyEmployee->getDefaultShopID(),
            associatedShopIds: $legacyEmployee->getAssociatedShopIds(),
            associatedShopGroupIds: $legacyEmployee->getAssociatedShopGroupIds()
        ));
    }

    /**
     * @Given I am not logged in as an employee
     */
    public function logsOutBackOffice()
    {
        Context::getContext()->employee = null;
        /** @var EmployeeContextDecorator $employeeContext */
        $employeeContext = CommonFeatureContext::getContainer()->get(EmployeeContextDecorator::class);
        $employeeContext->setOverriddenEmployee(null);
    }

    /**
     * @Given the current employee context has no id
     */
    public function useEmployeeContextWithoutId()
    {
        // Simulates the state where the context holds an Employee object whose id is null,
        // e.g. when a stock movement is triggered from the Admin API where the authenticated
        // principal is an API client rather than a back-office employee.
        Context::getContext()->employee = new LegacyEmployee();
        /** @var EmployeeContextDecorator $employeeContext */
        $employeeContext = CommonFeatureContext::getContainer()->get(EmployeeContextDecorator::class);
        $employeeContext->setOverriddenEmployee(null);
    }

    /**
     * @AfterFeature
     */
    public static function resetEmployeeContext(): void
    {
        Context::getContext()->employee = null;
        /** @var EmployeeContextDecorator $employeeContext */
        $employeeContext = CommonFeatureContext::getContainer()->get(EmployeeContextDecorator::class);
        $employeeContext->resetOverriddenEmployee();
    }
}
