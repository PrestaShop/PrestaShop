<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * AttributeGroupLang.
 */
#[ORM\Table]
#[ORM\Entity(repositoryClass: Repository\AttributeGroupLangRepository::class)]
class AttributeGroupLang
{
    #[ORM\JoinColumn(name: 'id_attribute_group', referencedColumnName: 'id_attribute_group', nullable: false, onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: AttributeGroup::class, inversedBy: 'attributeGroupLangs')]
    private AttributeGroup $attributeGroup;

    #[ORM\JoinColumn(name: 'id_lang', referencedColumnName: 'id_lang', nullable: false, onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Lang::class)]
    private Lang $lang;

    #[ORM\Column(name: 'name', type: 'string', length: 128)]
    private string $name;

    #[ORM\Column(name: 'public_name', type: 'string', length: 64)]
    private string $publicName;

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setPublicName(string $publicName): static
    {
        $this->publicName = $publicName;

        return $this;
    }

    public function getPublicName(): string
    {
        return $this->publicName;
    }

    public function setAttributeGroup(AttributeGroup $attributeGroup): static
    {
        $this->attributeGroup = $attributeGroup;

        return $this;
    }

    public function getAttributeGroup(): AttributeGroup
    {
        return $this->attributeGroup;
    }

    public function setLang(Lang $lang): static
    {
        $this->lang = $lang;

        return $this;
    }

    public function getLang(): Lang
    {
        return $this->lang;
    }
}
