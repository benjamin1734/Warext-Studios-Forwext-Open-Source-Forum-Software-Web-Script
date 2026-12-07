(() => {
  const buttons = document.querySelectorAll('[data-role-template]');
  if (!buttons.length) return;

  buttons.forEach((button) => {
    button.addEventListener('click', () => {
      const form = document.querySelector('#create-role form');
      const key = form?.querySelector('#ac-role-key');
      const name = form?.querySelector('#ac-role-name');
      const kind = form?.querySelector('#ac-role-kind');
      const template = form?.querySelector('[data-role-template-input]');
      const rulesPanel = form?.querySelector('[data-role-starter-rules]');
      const rulesList = form?.querySelector('[data-role-starter-rules-list]');
      const nodeRulesPanel = form?.querySelector('[data-role-starter-node-rules]');
      const nodeRulesList = form?.querySelector('[data-role-starter-node-rules-list]');
      const nodeSelect = form?.querySelector('[data-role-starter-node-id]');
      if (!key || !name || !kind) return;

      key.value = button.dataset.roleKey || '';
      name.value = button.dataset.roleName || '';
      kind.value = button.dataset.roleKind || 'staff';
      if (template) template.value = button.dataset.roleTemplate || '';
      if (rulesPanel && rulesList) {
        let permissions = {};
        try { permissions = JSON.parse(button.dataset.rolePermissions || '{}'); } catch (_) {}
        rulesList.replaceChildren();
        for (const [permission, defaultEffect] of Object.entries(permissions)) {
          const label = document.createElement('label');
          label.className = 'ac-role-starter-rule';
          const code = document.createElement('code');
          code.textContent = permission;
          const select = document.createElement('select');
          select.name = `starter_permissions[${permission}]`;
          for (const [value, text] of [['allow', 'İzin ver'], ['deny', 'Engelle'], ['inherit', 'Kalıtsın']]) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            option.selected = value === defaultEffect;
            select.append(option);
          }
          label.append(code, select);
          rulesList.append(label);
        }
        rulesPanel.hidden = Object.keys(permissions).length === 0;
      }
      if (nodeRulesPanel && nodeRulesList) {
        let permissions = {};
        try { permissions = JSON.parse(button.dataset.roleNodePermissions || '{}'); } catch (_) {}
        nodeRulesList.replaceChildren();
        for (const [permission, defaultEffect] of Object.entries(permissions)) {
          const label = document.createElement('label');
          label.className = 'ac-role-starter-rule';
          const code = document.createElement('code');
          code.textContent = permission;
          const select = document.createElement('select');
          select.name = `starter_node_permissions[${permission}]`;
          for (const [value, text] of [['allow', 'İzin ver'], ['deny', 'Engelle'], ['inherit', 'Kalıtsın']]) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            option.selected = value === defaultEffect;
            select.append(option);
          }
          label.append(code, select);
          nodeRulesList.append(label);
        }
        nodeRulesPanel.hidden = Object.keys(permissions).length === 0;
        if (nodeSelect) {
          nodeSelect.required = Object.keys(permissions).length > 0;
          if (!nodeSelect.required) nodeSelect.value = '';
        }
      }
      form.scrollIntoView({ behavior: 'smooth', block: 'center' });
      name.focus({ preventScroll: true });
    });
  });
})();
