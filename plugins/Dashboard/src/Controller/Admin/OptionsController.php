<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Global options (they apply to all servers unless overridden in the server options).
 */
class OptionsController extends AppController
{
    /**
     * Options that can be changed with the inline editor.
     */
    private const EDITABLE = ['value', 'locked'];

    /**
     * @return void
     */
    public function index(): void
    {
        $this->fetchTable('Options')->load(); // creates options that were added by a newer release
        $this->set('options', $this->fetchTable('Options')->find()->orderBy(['Options.id' => 'ASC'])->all());
    }

    /**
     * Inline edit (x-editable): pk = option id, name = column (value or locked), value = new value.
     *
     * @return \Cake\Http\Response
     */
    public function edit(): Response
    {
        $this->request->allowMethod(['post']);
        $name = (string)$this->request->getData('name');
        $value = (string)$this->request->getData('value');
        $id = $this->request->getData('pk');
        if (!$this->request->is('ajax') || !in_array($name, self::EDITABLE, true) || !is_numeric($id)) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        $options = $this->fetchTable('Options');
        $option = $options->find()->where(['Options.id' => (int)$id])->first();
        if (!$option) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        if ($name === 'locked') {
            $value = $value === '1' ? '1' : '0';
        } else {
            $error = \App\Model\Table\OptionsTable::invalidValue((string)$option->get('name'), $value);
            if ($error !== null) {
                return $this->inlineEditResponse($error);
            }
            $value = trim($value);
        }
        $option->setAccess($name, true);
        $option->set($name, $value);
        if (!$options->save($option)) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        $this->clearOptionCaches();

        return $this->inlineEditResponse('', $value);
    }

    /**
     * @return void
     */
    private function clearOptionCaches(): void
    {
        \Cake\Cache\Cache::clear('1hour');
    }
}
