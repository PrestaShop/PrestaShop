Contributing to PrestaShop
--------------------------

PrestaShop is an open-source e-commerce solution. Everyone is welcome and even encouraged to contribute with their own improvements.

PrestaShop is written mostly in PHP. Other languages used throughout are JavaScript (and TypeScript), HTML, CSS, the Smarty & Twig templating languages, SQL, and XML.

To contribute to the project, you should ideally be familiar with Git, the source code management system that PrestaShop uses, with the official repository being hosted on Github: 
* You can learn more about [Git](https://try.github.io/) (there are many tutorials available on the Web).
* You can get help on [Github](https://help.github.com/).
* Windows users can get a nice interface for Git by installing [TortoiseGit](https://tortoisegit.org/).

There are number of ways to contribute, it is not only about coding! You can read more about contributing on the [project's website][get-involved].

### About licenses

* All core files you commit in your pull request must respect/use the [Open Software License (OSL 3.0)][osl].
* All modules files you commit in your pull request must respect/use the [Academic Free License (AFL 3.0)][afl].


[osl]: https://opensource.org/licenses/OSL-3.0
[afl]: https://opensource.org/licenses/AFL-3.0
[get-involved]: https://www.prestashop-project.org/get-involved/

### Branches

The PrestaShop project adopts [our own flavor of git flow branching strategy](https://build.prestashop-project.org/news/2015/introducing-new-branching-model-prestashop/).

tl;dr Target the lowest branch the change applies to; it is merged upward, so one pull request is enough.

* Bug fixes go to the most recent release branch: the `X.Y.x` branch with the highest version number among the [supported branches](https://github.com/PrestaShop/PrestaShop/branches).
* New features go to [the develop branch](https://github.com/PrestaShop/PrestaShop). Backward-incompatible changes are only accepted in a major version, see the [backward compatibility promise](https://github.com/PrestaShop/adr/blob/master/0017-backward-compatibility-promise.md).
* Older release branches, such as the 8.x LTS, only receive security fixes. Never disclose a vulnerability in a public pull request: follow the [security policy](.github/SECURITY.md) instead.
