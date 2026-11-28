<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\BrandingService;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Logos of the site (Dashboard > Options > Website Options): upload your own or go back to the XLRstats logos.
 * Super admins only (like the options).
 */
class BrandingController extends AppController
{
    /**
     * Upload a logo.
     *
     * @return \Cake\Http\Response
     */
    public function save(): Response
    {
        $this->request->allowMethod(['post']);
        $kind = (string)$this->request->getData('kind');
        $label = BrandingService::KINDS[$kind]['label'] ?? '';
        $error = BrandingService::save($kind, $this->request->getUploadedFile('logo'));
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);
        } else {
            $this->Flash->set(__('The {0} has been saved.', mb_strtolower(__($label))), ['key' => 'success']);
        }

        return $this->redirect(['controller' => 'Options', 'action' => 'index', '#' => 'website']);
    }

    /**
     * Back to the standard XLRstats logo.
     *
     * @return \Cake\Http\Response
     */
    public function reset(): Response
    {
        $this->request->allowMethod(['post']);
        $kind = (string)$this->request->getData('kind');
        $label = BrandingService::KINDS[$kind]['label'] ?? '';
        $error = BrandingService::reset($kind);
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);
        } else {
            $this->Flash->set(__('The standard XLRstats {0} is shown again.', mb_strtolower(__($label))), ['key' => 'success']);
        }

        return $this->redirect(['controller' => 'Options', 'action' => 'index', '#' => 'website']);
    }
}
