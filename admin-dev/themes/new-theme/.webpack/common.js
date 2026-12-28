/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */
const path = require('path');
const webpack = require('webpack');
const {CleanWebpackPlugin} = require('clean-webpack-plugin');
const CopyPlugin = require('copy-webpack-plugin');
const {VueLoaderPlugin} = require('vue-loader');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const RemoveEmptyScriptsPlugin = require('webpack-remove-empty-scripts');
const bourbon = require('bourbon');
const ForkTsCheckerWebpackPlugin = require('fork-ts-checker-webpack-plugin');
const HtmlWebpackPlugin = require('html-webpack-plugin');
const FontPreloadPlugin = require('webpack-font-preload-plugin');
const CssoWebpackPlugin = require('csso-webpack-plugin').default;

module.exports = {
  // Webpack 5 defaults to no cache at all in production, so every `npm run build`
  // recompiled and re-minified the whole tree from scratch. Persisting it between runs
  // is the bulk of this theme's build time.
  //
  // cacheDirectory is deliberately left at its default, node_modules/.cache/webpack:
  // `npm ci` wipes it along with the dependencies it was built against, and the release
  // packager already excludes node_modules from the shipped archive.
  cache: {
    type: 'filesystem',
    // Default maxAge is 60 days, which lets packs from long-gone branches pile up
    // (dev and prod keep separate caches, so the directory grows twice as fast).
    // A week is plenty to cover day-to-day work.
    maxAge: 7 * 24 * 60 * 60 * 1000,
    buildDependencies: {
      // webpack.config.js requires prod.js/dev.js, which require this file; webpack
      // hashes each entry together with its dependencies, so it covers all three.
      //
      // tsconfig.json is listed separately: esbuild-loader reads it directly and never
      // calls addDependency, so without this a change to compilerOptions would leave
      // every cached TypeScript module valid and silently produce a stale build.
      config: [
        path.resolve(__dirname, '../webpack.config.js'),
        path.resolve(__dirname, '../tsconfig.json'),
      ],
    },
  },
  externals: {
    jquery: 'jQuery',
  },
  entry: {
    address: './js/pages/address',
    alias_form: './js/pages/alias/form',
    administration: './js/pages/administration',
    api_client: './js/pages/api-client',
    api_client_form: './js/pages/api-client/form',
    attachment: './js/pages/attachment',
    attribute: './js/pages/attribute',
    attribute_form: './js/pages/attribute/form',
    attribute_group: './js/pages/attribute-group',
    attribute_group_form: './js/pages/attribute-group/form',
    backup: './js/pages/backup',
    business_entity: './js/pages/business-entity',
    business_entity_form: './js/pages/business-entity/form',
    carrier: './js/pages/carrier',
    carrier_form: './js/pages/carrier/form',
    cart: './js/pages/cart',
    cart_rule: './js/pages/cart-rule',
    cart_rule_form: './js/pages/cart-rule/form',
    catalog: './js/app/pages/catalog',
    catalog_price_rule: './js/pages/catalog-price-rule',
    catalog_price_rule_form: './js/pages/catalog-price-rule/form',
    catalog_product: './js/pages/catalog/product',
    category: './js/pages/category',
    category_edit: './js/pages/category/edit',
    chartjs: './js/libs/chartjs',
    cldr: './js/app/cldr',
    cms_page: './js/pages/cms-page',
    cms_page_form: './js/pages/cms-page/form',
    combination_bulk: './js/pages/product/combination/bulk',
    combination_form: './js/pages/product/combination/form',
    contacts: './js/pages/contacts',
    country: './js/pages/country',
    country_form: './js/pages/country/form',
    create_product: './js/pages/product/create/create-product',
    create_product_default_theme: './scss/pages/product/create_product_default_theme.scss',
    credit_slip: './js/pages/credit-slip',
    currency: './js/pages/currency',
    currency_form: './js/pages/currency/form',
    customer: './js/pages/customer/index',
    customer_address_form: './js/pages/address/form',
    customer_b2b_form: './js/pages/customer-b2b/form',
    customer_form: './js/pages/customer/form',
    customer_group_form: './js/pages/customer-groups/form',
    customer_groups: './js/pages/customer-groups',
    customer_outstanding: './js/pages/outstanding',
    customer_preferences: './js/pages/customer-preferences',
    customer_thread: './js/pages/customer-thread/index',
    customer_thread_view: './js/pages/customer-thread/view',
    customer_threads: './scss/pages/customer_thread/customer_thread.scss',
    discount: './js/pages/discount',
    discount_form: './js/pages/discount/form',
    email: './js/pages/email',
    email_body_translation: './js/pages/email-body-translation',
    email_body_translation_form: './js/pages/email-body-translation/form',
    employee: './js/pages/employee/index',
    employee_form: './js/pages/employee/form',
    error: './js/pages/error',
    extra_property_definition: './js/pages/extra-property-definition',
    extra_property_definition_form: './js/pages/extra-property-definition/form',
    feature: './js/pages/feature',
    feature_flag: './js/pages/feature-flag/index',
    feature_form: './js/pages/feature/form',
    feature_value: './js/pages/feature/feature-value',
    feature_value_form: './js/pages/feature/feature-value/form',
    form_popover_error: './js/components/form/form-popover-error',
    geolocation: './js/pages/geolocation',
    image_settings: './js/pages/image-settings',
    imports: './js/pages/import',
    improve_design_positions: './js/pages/improve/design_positions',
    invoices: './js/pages/invoices',
    language: './js/pages/language',
    light_theme: './scss/light_theme.scss',
    localization: './js/pages/localization',
    login: './scss/pages/login/login.scss',
    login_form: './js/pages/login',
    logs: './js/pages/logs',
    main: './js/theme',
    maintenance: './js/pages/maintenance',
    manufacturer: './js/pages/manufacturer',
    manufacturer_address_form: './js/pages/manufacturer/manufacturer_address_form',
    order_return: './js/pages/order-return',
    order_return_form: './js/pages/order-return/form',
    meta: './js/pages/meta',
    module: './js/pages/module',
    module_card: './js/app/pages/module-card',
    monitoring: './js/pages/monitoring',
    multistore_dropdown: './js/components/multistore-dropdown',
    multistore_header: './js/components/multistore-header',
    order: './js/pages/order',
    order_create: './js/pages/order/create',
    order_delivery: './js/pages/order/delivery',
    order_message: './js/pages/order_message',
    order_message_form: './js/pages/order_message/form',
    order_preferences: './js/pages/order-preferences',
    order_return_states_form: './js/pages/order-return-states/form',
    order_states: './js/pages/order-states',
    order_states_form: './js/pages/order-states/form',
    order_view: './js/pages/order/view',
    orders: './scss/pages/orders/orders.scss',
    payment_preferences: './js/pages/payment-preferences',
    performance_preferences: './js/pages/performance-preferences',
    permission: './js/pages/permission',
    permissions: './scss/pages/permissions/permissions.scss',
    pre_select_product_shop: './js/pages/product/shop/pre-select-product-shop',
    product: './scss/pages/product/product_page.scss',
    product_catalog: './scss/pages/product/products_catalog.scss',
    product_create: './js/pages/product/create',
    product_edit: './js/pages/product/edit',
    product_index: './js/pages/product/grid/index',
    product_page: './js/product-page/index',
    product_preferences: './js/pages/product-preferences',
    product_shops: './js/pages/product/shop',
    profiles: './js/pages/profiles',
    reset_password: './js/pages/login/reset-password',
    rtl: './scss/rtl.scss',
    search: './js/pages/search',
    search_engine: './js/pages/search-engine',
    search_preferences: './js/pages/search/preferences',
    security: './js/pages/security',
    shipping_preferences: './js/pages/shipping-preferences',
    specific_price_form: './js/pages/product/specific-price/form',
    sql_manager: './js/pages/sql-manager',
    quick_access: './js/pages/quick-access',
    state: './js/pages/state',
    stock: './js/app/pages/stock',
    stock_page: './scss/pages/stock/stock_page.scss',
    store: './js/pages/store',
    store_form: './js/pages/store/form',
    supplier: './js/pages/supplier',
    supplier_form: './js/pages/supplier/supplier-form',
    tag: './js/pages/tag',
    tag_form: './js/pages/tag/form',
    tax: './js/pages/tax',
    tax_rules: './js/pages/tax-rules',
    tax_rules_form: './js/pages/tax-rules/form',
    tax_rules_group: './js/pages/tax-rules-group',
    tax_rules_group_form: './js/pages/tax-rules-group/form',
    theme: './scss/theme.scss',
    themes: './js/pages/themes',
    title: './js/pages/title',
    title_form: './js/pages/title/form',
    translation_settings: './js/pages/translation-settings',
    translations: './js/app/pages/translations',
    webservice: './js/pages/webservice',
    zone: './js/pages/zone',
  },
  output: {
    publicPath: '',
    path: path.resolve(__dirname, '../public'),
    filename: '[name].bundle.js',
    libraryTarget: 'window',
    library: '[name]',

    sourceMapFilename: '[name].[hash:8].map',
    chunkFilename: '[id].[hash:8].js',
  },
  optimization: {
    splitChunks: {
      cacheGroups: {
        // Libraries embedded both in main.bundle.js and in page bundles: they are downloaded and parsed once.
        // Every page loading main.bundle.js loads shared_vendors.bundle.js first (see core_javascript.html.twig).
        // Each bundle keeps its own runtime, so each one still gets its own instance of these modules.
        sharedVendors: {
          name: 'shared_vendors',
          test: /[\\/]node_modules[\\/](typeahead\.js|bootstrap-colorpicker)[\\/].*\.js$/,
          chunks: 'initial',
          enforce: true,
        },
      },
    },
  },
  resolve: {
    extensions: ['.ts', '.js', '.vue', '.json'],
    alias: {
      vue: 'vue/dist/vue.esm-bundler.js',
      '@app': path.resolve(__dirname, '../js/app'),
      '@js': path.resolve(__dirname, '../js'),
      '@pages': path.resolve(__dirname, '../js/pages'),
      '@components': path.resolve(__dirname, '../js/components'),
      '@scss': path.resolve(__dirname, '../scss'),
      '@node_modules': path.resolve(__dirname, '../node_modules'),
      '@PSVue': path.resolve(__dirname, '../js/vue'),
      '@PSTypes': path.resolve(__dirname, '../js/types'),
      '@images': path.resolve(__dirname, '../img'),
    },
  },
  module: {
    rules: [
      {
        test: /\.vue$/,
        loader: 'vue-loader',
      },
      {
        test: /\.js$/,
        include: path.resolve(__dirname, '../js'),
        use: [
          {
            loader: 'esbuild-loader',
          },
        ],
      },
      {
        test: /\.ts?$/,
        include: path.resolve(__dirname, '../js'),
        loader: 'esbuild-loader',
        options: {
          loader: 'ts',
          target: 'es2015',
        },
        exclude: /node_modules/,
      },
      {
        test: /jquery-ui\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
            },
          },
        },
      },
      {
        test: /jquery\.magnific-popup\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
              exports: false,
            },
          },
        },
      },
      {
        test: /bloodhound\.min\.js/,
        use: [
          {
            loader: 'expose-loader',
            options: {
              exposes: 'Bloodhound',
            },
          },
        ],
      },
      {
        test: require.resolve('dropzone'),
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              module: false,
            },
          },
        },
      },
      {
        test: require.resolve('moment'),
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
            },
          },
        },
      },
      {
        test: /typeahead\.jquery\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
              exports: false,
            },
          },
        },
      },
      {
        test: /bootstrap-tokenfield\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
              exports: false,
            },
          },
        },
      },
      {
        test: /bootstrap-datetimepicker\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
              exports: false,
            },
          },
        },
      },
      {
        test: /bootstrap-colorpicker\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              define: false,
              exports: false,
            },
          },
        },
      },
      {
        test: /jwerty\/jwerty\.js/,
        loader: 'imports-loader',
        options: {
          wrapper: {
            thisArg: 'window',
            args: {
              module: false,
            },
          },
        },
      },
      {
        test: /\.css$/,
        use: [
          {
            loader: MiniCssExtractPlugin.loader,
          },
          'css-loader',
        ],
      },
      {
        test: /\.scss$/,
        include: /scss/,
        use: [
          MiniCssExtractPlugin.loader,
          {
            loader: 'css-loader',
            options: {
              sourceMap: true,
            },
          },
          {
            loader: 'postcss-loader',
            options: {
              sourceMap: true,
            },
          },
          {
            loader: 'sass-loader',
            options: {
              sourceMap: true,
              sassOptions: {
                includePaths: bourbon.includePaths,
              },
            },
          },
        ],
      },
      {
        test: /\.scss$/,
        include: /js/,
        use: ['vue-style-loader', 'css-loader', 'sass-loader'],
      },
      // FILES
      {
        test: /.(jpg|png|woff2?|eot|otf|ttf|svg|gif)$/,
        type: 'asset/resource',
        generator: {
          filename: '[hash][ext]',
        },
        exclude: /MaterialIcons-Regular\.(woff2?|ttf)$/,
      },
      {
        test: /MaterialIcons-Regular\.(woff2?|ttf)$/,
        type: 'asset/resource',
        generator: {
          filename: '[hash].preload.[ext]',
        },
      },
    ],
  },
  plugins: [
    new RemoveEmptyScriptsPlugin(),
    new CleanWebpackPlugin({
      cleanOnceBeforeBuildPatterns: ['!theme.rtlfix'],
    }),
    new MiniCssExtractPlugin({filename: '[name].css'}),
    new webpack.ProvidePlugin({
      moment: 'moment', // needed for bootstrap datetime picker
      $: 'jquery', // needed for jquery-ui
      jQuery: 'jquery',
    }),
    new CopyPlugin({
      patterns: [{from: 'static'}],
    }),
    new VueLoaderPlugin(),
    new ForkTsCheckerWebpackPlugin({
      typescript: {
        extensions: {
          vue: {
            enabled: true,
            compiler: '@vue/compiler-sfc',
          },
        },
        diagnosticOptions: {
          semantic: true,
          syntactic: true,
        },
      },
    }),
    new HtmlWebpackPlugin({
      filename: 'preload.tpl',
      templateContent: '{{{preloadLinks}}}',
      inject: false,
    }),
    new HtmlWebpackPlugin({
      filename: 'preload.html.twig',
      templateContent: '{{{preloadLinks}}}',
      inject: false,
    }),
    new webpack.DefinePlugin({
      __VUE_OPTIONS_API__: true,
      __VUE_PROD_DEVTOOLS__: false,
    }),
    new FontPreloadPlugin({
      index: 'preload.tpl',
      extensions: ['woff2'],
      filter: /preload/,
      // eslint-disable-next-line
      replaceCallback: ({indexSource, linksAsString}) => indexSource.replace('{{{preloadLinks}}}', linksAsString.replace(/href="/g, 'href="{$admin_dir}')),
    }),
    new FontPreloadPlugin({
      index: 'preload.html.twig',
      extensions: ['woff2'],
      filter: /preload/,
      // eslint-disable-next-line
      replaceCallback: ({indexSource, linksAsString}) => indexSource.replace('{{{preloadLinks}}}', linksAsString.replace(/href="([^"]+)"/g, 'href="{{ asset(\'themes/new-theme/public/$1\') }}"')),
    }),
    new CssoWebpackPlugin({
      forceMediaMerge: true,
    }),
  ],
};
