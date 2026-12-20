class PostSource{}

/** @param {HTMLElement} original_input */
PostSource.trigger = function(original_input) {
    original_input.removeAttribute("onfocus");
    original_input.type = "hidden";
    original_input.inputs = [];

    const dummy_input = PostSource.create_input(original_input);
    const button = PostSource.create_button(original_input);

    const container = document.createElement("DIV");
    container.classList.add("upload-source-container");

    container.append(dummy_input, button);
    original_input.parentNode.append(container);
    dummy_input.focus();
}

/** @param {HTMLElement} original_input */
PostSource.collect = function(original_input) {
    const sources = [];
    original_input.inputs.forEach(el => sources.push(el.value));
    original_input.value = sources.join("\n");
}

/** @param {HTMLElement} original_input */
PostSource.create_button = function(original_input) {
    const button = document.createElement("BUTTON");
    button.classList.add("add-source");
    button.innerHTML = "[+]";
    button.title = "Add more sources";
    button.addEventListener("click", (e) => {
        e.preventDefault();
        original_input.parentNode.append(PostSource.create_input(original_input));
    });
    return button;
}

/** @param {HTMLElement} original_input */
PostSource.create_input = function(original_input) {
    const input = document.createElement("INPUT");
    input.type = "text";
    if (original_input.inputs.length > 0) {
        input.placeholder = "more sources...";
    }
    input.addEventListener("input", () => PostSource.collect(original_input));
    input.addEventListener("blur", () => PostSource.collect(original_input));
    original_input.inputs.push(input);
    return input;
}