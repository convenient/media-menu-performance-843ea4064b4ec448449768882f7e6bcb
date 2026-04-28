I have applied 2 performance fixes to a hyva instance which is using the following functionalities
- https://docs.hyva.io/hyva-commerce/features/media-optimization/index.html
- https://docs.hyva.io/hyva-commerce/features/menu-builder/index.html

# Image handling

The hyva media compression is properly handling and compressing images on the frontend.

It's doing a good job, and we can see that some large `.png` files are nicely converted to webp and rendered on the frontend. Some images have gone from `1.4M` to `68k` so this is much better for FCP/LCP.

However, it seems that these files are still being fully read and parsed by PHP each page load which causes unnecessary slowness. We had a page go to ~12 seconds because it had a large amount of unoptimised `png` files uploaded, these images were optimised by the tooling and displayed much nicer on the frontend, but the page was still loading slowly.

Each call to `getResponsivePictureHtml` will end up calling `getCurrentSize`, and the current implementation loads the full image before analysing its size. This causes issues when the initial provided image is large. See trace below pointing to `getCurrentSize`

```
#1 vendor/hyva-themes/commerce-module-media-optimization/src/Service/Resize/ImagickResizeEngine.php(35):
#2 vendor/hyva-themes/commerce-module-media-optimization/src/Service/Optimizer.php(61): Hyva\MediaOptimization\Service\Resize\ImagickResizeEngine->getCurrentSize('wysiwyg/Rectang...')
#3 vendor/hyva-themes/commerce-module-media-optimization/src/Model/Media/MediaHtmlProvider.php(89): Hyva\MediaOptimization\Service\Optimizer->getOptimizedImages('wysiwyg/Rectang...', 1200, 1792)
#4 vendor/hyva-themes/commerce-module-media-optimization/src/Model/Media/MediaHtmlProvider.php(59): Hyva\MediaOptimization\Model\Media\MediaHtmlProvider->getOptimizedPictureTagHtml(Array, Array, Array)
#5 vendor/hyva-themes/magento2-theme-module/src/ViewModel/Media.php(88): Hyva\MediaOptimization\Model\Media\MediaHtmlProvider->getPictureHtml(Array, Array, Array)
#6 app/design/frontend/redacted.phtml(105): Hyva\Theme\ViewModel\Media->getResponsivePictureHtml(Array, Array, Array)
```

My fix here is to use a cheap call to `getimagesize` which only looks at metadata and fall back to the existing implementation if it fails with a warning logged. This massively improves page load time for a page with many large `.png` files uploaded and we're back to a sub second page load.

See `perf.patch` for the fix I have applied to my instance.

And just to demonstrate the difference in calculation of image sizes
```bash
$ php benchmark-imagick.php
Imagick::readImageBlob(): 100 iterations in 3.789176 seconds (0.037892 seconds per call)

$ php benchmark-getimagesize.php
getimagesize(): 100 iterations in 0.000626 seconds (0.000006 seconds per call)
```

# Menu performance

These above large images were uploaded into the hyva menu, which resulted in this issue being present on every page of the site.

This has highlighted that the menu was not being cached/shared across different page loads. I don't love using cache as a mechanism of improving performance, but in the case of the top menu I do not mind storing it in varnish. 

By default magento flags its topnav with a ttl like so
```xml
<block class="Magento\Theme\Block\Html\Topmenu" name="catalog.topnav" template="Magento_Theme::html/topmenu.phtml" ttl="3600" before="-"/>
```

This allows it to be handled as an ESI and shared across different pages.

We added our menus by following this approach
https://docs.hyva.io/hyva-commerce/features/menu-builder/configuration.html#using-layout-xml#approach-1-define-in-layout-xml

I made the following style of changes to ensure that these blocks were eligible for varnish cache

```diff
// your_module/view/frontend/layout/default.xml

- <block class="Hyva\MenuBuilder\Block\Menu" name="hyva_menu_block">
+ <block class="Hyva\MenuBuilder\Block\Menu" name="hyva_menu_block" ttl="3600">
      <arguments>
          <argument name="menu_identifier" xsi:type="string">my_menu</argument>
      </arguments>
  </block>

// your_module/view/frontend/templates/example.phtml

- <?= $block->getChildBlock('hyva_menu_block')->toHtml(); ?>
+ <?= $block->getChildHtml('hyva_menu_block'); ?>
```

- The TTL makes it ESI valid 
- The call going through `getChildHtml` triggers `renderElement` (https://github.com/magento/magento2/blob/6c67a9b503c5cd2ad414493b37d1aaaa60e3d385/lib/internal/Magento/Framework/View/Element/AbstractBlock.php#L527)
- `renderElement` dispatches `core_layout_render_element` (https://github.com/magento/magento2/blob/6c67a9b503c5cd2ad414493b37d1aaaa60e3d385/lib/internal/Magento/Framework/View/Layout.php#L567)
- Which kicks off `ProcessLayoutRenderElement` which processes the ESI (https://github.com/magento/magento2/blob/6c67a9b503c5cd2ad414493b37d1aaaa60e3d385/app/code/Magento/PageCache/Observer/ProcessLayoutRenderElement.php#L147)
