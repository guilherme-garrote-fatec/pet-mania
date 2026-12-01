(() => {
  const modal = document.querySelector(".modal");
  if (modal instanceof HTMLDialogElement && !modal.open) {
    modal.showModal();
    modal.querySelector("input:not([type=hidden]), select")?.focus();
  }

  const sidebar = document.querySelector("#sidebar");
  const closeMenu = () => {
    sidebar?.classList.remove("sidebar--open");
    document.body.classList.remove("menu-open");
  };

  document.querySelector("[data-menu-toggle]")?.addEventListener("click", () => {
    sidebar?.classList.toggle("sidebar--open");
    document.body.classList.toggle("menu-open");
  });
  document.querySelector("[data-menu-close]")?.addEventListener("click", closeMenu);

  document.querySelectorAll("[data-notice-close]").forEach((button) => {
    button.addEventListener("click", () => button.closest(".notice")?.remove());
  });

  document.querySelectorAll("form[data-confirm]").forEach((form) => {
    form.addEventListener("submit", (event) => {
      if (!window.confirm(form.getAttribute("data-confirm") || "Confirmar esta ação?")) {
        event.preventDefault();
      }
    });
  });

  const clientSelect = document.querySelector("[data-client-select]");
  const petSelect = document.querySelector("[data-pet-select]");
  const updatePets = () => {
    if (!clientSelect || !petSelect) return;
    const selectedClient = clientSelect.value;
    [...petSelect.options].forEach((option) => {
      if (!option.value) return;
      const visible = option.dataset.client === selectedClient;
      option.hidden = !visible;
      option.disabled = !visible;
      if (!visible && option.selected) petSelect.value = "";
    });
  };
  clientSelect?.addEventListener("change", updatePets);
  updatePets();

  const productSelect = document.querySelector("[data-sale-product]");
  const quantityInput = document.querySelector("[data-sale-quantity]");
  const total = document.querySelector("[data-sale-total]");
  const updateSaleTotal = () => {
    if (!productSelect || !quantityInput || !total) return;
    const selected = productSelect.selectedOptions[0];
    const price = Number(selected?.dataset.price || 0);
    const stock = Number(selected?.dataset.stock || 0);
    const quantity = Math.max(0, Number(quantityInput.value || 0));
    quantityInput.max = String(stock);
    total.textContent = new Intl.NumberFormat("pt-BR", {
      style: "currency",
      currency: "BRL",
    }).format(price * quantity);
  };
  productSelect?.addEventListener("change", updateSaleTotal);
  quantityInput?.addEventListener("input", updateSaleTotal);
  updateSaleTotal();


  // Linhas repetíveis (pets do cliente, itens da OS): <template data-row-template="x">
  // com __INDEX__ é clonado em [data-rows="x"] ao clicar em [data-add-row="x"].
  let rowCounter = 1000;
  const money = (value) =>
    new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(value);

  const orderTotal = document.querySelector("[data-order-total]");
  const updateOrderTotal = () => {
    if (!orderTotal) return;
    let sum = 0;
    document.querySelectorAll("[data-order-items] [data-row]").forEach((row) => {
      const option = row.querySelector("[data-order-item]")?.selectedOptions[0];
      const quantity = Math.max(0, Number(row.querySelector("[data-order-quantity]")?.value || 0));
      sum += Number(option?.dataset.price || 0) * quantity;
    });
    orderTotal.textContent = money(sum);
  };

  document.querySelectorAll("[data-add-row]").forEach((button) => {
    button.addEventListener("click", () => {
      const name = button.getAttribute("data-add-row");
      const template = document.querySelector(`template[data-row-template="${name}"]`);
      const list = document.querySelector(`[data-rows="${name}"]`);
      if (!(template instanceof HTMLTemplateElement) || !list) return;
      const html = template.innerHTML.replaceAll("__INDEX__", String(rowCounter++));
      list.insertAdjacentHTML("beforeend", html);
      list.lastElementChild?.querySelector("input, select")?.focus();
      updateOrderTotal();
    });
  });

  document.addEventListener("click", (event) => {
    const button = event.target instanceof Element ? event.target.closest("[data-remove-row]") : null;
    if (!button) return;
    const row = button.closest("[data-row]");
    const list = row?.parentElement;
    if (row && list && list.querySelectorAll("[data-row]").length > 1) {
      row.remove();
    } else if (row) {
      row.querySelectorAll("input:not([type=hidden])").forEach((input) => {
        input.value = input.type === "number" ? "1" : "";
      });
      row.querySelectorAll("select").forEach((select) => (select.selectedIndex = 0));
    }
    updateOrderTotal();
  });

  document.addEventListener("input", (event) => {
    if (event.target instanceof Element && event.target.closest("[data-order-items]")) updateOrderTotal();
  });
  document.addEventListener("change", (event) => {
    if (event.target instanceof Element && event.target.closest("[data-order-items]")) updateOrderTotal();
  });
  updateOrderTotal();

  // Máscaras de CPF e telefone.
  const masks = {
    cpf: (digits) =>
      digits
        .slice(0, 11)
        .replace(/(\d{3})(\d)/, "$1.$2")
        .replace(/(\d{3})\.(\d{3})(\d)/, "$1.$2.$3")
        .replace(/(\d{3})(\d{1,2})$/, "$1-$2"),
    phone: (digits) => {
      const d = digits.slice(0, 11);
      if (d.length <= 2) return d.length ? `(${d}` : "";
      if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
      if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;
      return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
    },
  };
  document.querySelectorAll("[data-mask]").forEach((input) => {
    const mask = masks[input.getAttribute("data-mask")];
    if (!mask) return;
    input.addEventListener("input", () => {
      input.value = mask(input.value.replace(/\D/g, ""));
    });
  });

  document.querySelector("[data-date-navigation]")?.addEventListener("change", (event) => {
    const date = event.currentTarget.value;
    if (date) window.location.href = `?page=schedule&date=${encodeURIComponent(date)}`;
  });
})();
