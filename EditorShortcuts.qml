import QtQuick

Item {
  id: root
  visible: false
  property bool active: true
  readonly property TextInput focusedEditor: Window.window ? (Window.window.activeFocusItem as TextInput) : null

  Shortcut {
    // Omarchy can translate Super+V to Ctrl+Shift+V over a terminal.
    sequences: ["Meta+V", "Ctrl+Shift+V"]
    enabled: root.active && root.focusedEditor !== null && root.focusedEditor.enabled && !root.focusedEditor.readOnly
    onActivated: root.focusedEditor.paste()
  }

  Shortcut {
    // Omarchy can translate Super+C to Ctrl+Shift+C over a terminal.
    sequences: ["Meta+C", "Ctrl+Shift+C"]
    enabled: root.active && root.focusedEditor !== null && root.focusedEditor.selectedText !== ""
    onActivated: root.focusedEditor.copy()
  }
}
