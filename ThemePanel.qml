import QtQuick
import QtQuick.Controls as Controls
import qs.Commons
import qs.Commons as Commons
import qs.Ui as Ui

Column {
  id: root
  required property var host
  property bool favoritesOnly: false
  property string selectedId: ""
  property bool galleryOpen: false
  property bool renameOpen: false
  property string pendingRenameId: ""
  function saveName(name) {
    pendingRenameId = root.selected.id
    root.host.invoke("rename", pendingRenameId, name)
  }
  Connections {
    target: root.host
    function onBusyChanged() {
      if (!root.host.busy && root.pendingRenameId !== "") {
        if (!root.host.failed && root.selected && root.selected.id === root.pendingRenameId) renameField.text = root.selected.name
        root.pendingRenameId = ""
      }
    }
  }
  readonly property string selectedThemeId: selected ? selected.id : ""
  readonly property real remainingHeight: Math.max(0, root.height - currentRow.height - search.height - filters.height - details.height - divider.height - root.spacing * 5)
  onSelectedThemeIdChanged: { galleryOpen = false; renameOpen = false }
  readonly property Item focusTarget: search
  readonly property var results: {
    var terms = search.text.toLowerCase().trim().split(/\s+/).filter(function(term) { return term !== "" })
    return host.themes.filter(function(theme) {
      return (!root.favoritesOnly || theme.favorite) && terms.every(function(term) { return theme.searchText.toLowerCase().indexOf(term) !== -1 })
    })
  }
  readonly property var selected: {
    for (var i = 0; i < host.themes.length; i++) if (host.themes[i].id === selectedId) return host.themes[i]
    for (var j = 0; j < host.themes.length; j++) if (host.themes[j].active) return host.themes[j]
    return host.themes.length ? host.themes[0] : null
  }
  spacing: Style.space(8)

  Row {
    id: currentRow
    width: parent.width
    spacing: Style.space(6)
    Text {
      width: parent.width - previousButton.width - parent.spacing
      anchors.verticalCenter: parent.verticalCenter
      text: root.host.text("themes.current").arg(root.host.activeName)
      textFormat: Text.PlainText
      elide: Text.ElideRight
      color: Commons.Color.accent
      font.family: root.host.themeFont
      font.pixelSize: Style.font.body
    }
    Ui.Button {
      id: previousButton
      objectName: "previousThemeButton"
      text: root.host.text("themes.previous")
      tooltipText: root.host.previousName ? root.host.text("themes.previousHelp").arg(root.host.previousName) : root.host.text("themes.noPrevious")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.host.busy && root.host.previous !== ""
      onClicked: root.host.invoke("previous", "")
    }
  }
  Ui.TextField {
    id: search
    objectName: "themeSearchField"
    width: parent.width
    maximumLength: 160
    placeholderText: root.host.text("themes.search")
    font.family: root.host.themeFont
    foreground: Commons.Color.popups.text
    selectByMouse: true
    onTextChanged: list.positionViewAtBeginning()
    Keys.onEscapePressed: {
      if (text !== "") clear()
      else root.host.close()
    }
    Keys.onDownPressed: { list.forceActiveFocus(); list.currentIndex = 0 }
  }
  Row {
    id: filters
    width: parent.width
    spacing: Style.space(6)
    Ui.Button {
      objectName: "favoritesOnlyButton"
      text: root.host.text("themes.favorites")
      selected: root.favoritesOnly
      fontFamily: root.host.themeFont
      foreground: root.favoritesOnly ? Commons.Color.accent : Commons.Color.popups.text
      focusable: true
      onClicked: { root.favoritesOnly = !root.favoritesOnly; list.positionViewAtBeginning() }
    }
    Ui.Button {
      objectName: "themeSortButton"
      text: root.host.text("sort." + root.host.sortOrder)
      tooltipText: root.host.text("sort.help")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.host.busy
      onClicked: {
        var choices = ["name", "favorites", "recent", "updates"]
        root.host.invoke("sort", choices[(choices.indexOf(root.host.sortOrder) + 1) % choices.length])
      }
    }
    Ui.PanelActionButton {
      objectName: "refreshThemesButton"
      anchors.verticalCenter: parent.verticalCenter
      iconText: "󰑐"
      tooltipText: root.host.text("themes.refresh")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.host.busy
      onClicked: {
        if (root.galleryOpen && root.selected) root.host.invoke("backgrounds", root.selected.id)
        else root.host.refresh()
      }
    }
    Ui.Button {
      objectName: "checkThemeUpdatesButton"
      text: root.host.text("themes.check")
      fontFamily: root.host.themeFont
      foreground: Commons.Color.popups.text
      focusable: true
      enabled: !root.host.busy
      onClicked: root.host.invoke("check", "")
    }
  }
  Column {
    id: details
    objectName: "themeDetails"
    width: parent.width
    spacing: Style.space(5)
    Image {
      objectName: "themePreviewImage"
      width: parent.width
      height: Style.space(115)
      source: root.galleryOpen && backgrounds.selectedImage ? backgrounds.selectedImage.url : root.selected ? root.selected.preview : ""
      asynchronous: true
      sourceSize.width: 840
      sourceSize.height: 300
      fillMode: Image.PreserveAspectCrop
      visible: status === Image.Ready || status === Image.Loading
    }
    Row {
      width: parent.width
      spacing: Style.space(3)
      Repeater {
        model: root.selected ? root.selected.palette : []
        Rectangle {
          required property var modelData
          width: Style.space(20)
          height: Style.space(10)
          color: modelData.color
          HoverHandler { id: swatchHover }
          Ui.PanelToolTip {
            visible: swatchHover.hovered
            text: modelData.name + " " + modelData.color
            fontFamily: root.host.themeFont
            y: parent.height
          }
        }
      }
    }
    Row {
      width: parent.width
      spacing: Style.space(5)
      Text {
        width: Math.max(0, parent.width - folderButton.width - sourceButton.width - Style.space(10))
        anchors.verticalCenter: parent.verticalCenter
        text: root.selected ? root.selected.name : ""
        textFormat: Text.PlainText
        color: Commons.Color.popups.text
        elide: Text.ElideRight
        font.family: root.host.themeFont
        font.pixelSize: Style.font.body
      }
      Ui.Button {
        id: sourceButton
        objectName: "themeSourceButton"
        text: root.host.text("themes.source")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy && root.selected !== null && root.selected.sourceUrl !== ""
        onClicked: root.host.invoke("source", root.selected.id)
      }
      Ui.Button {
        id: folderButton
        objectName: "themeFolderButton"
        text: root.host.text("themes.folder")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy && root.selected !== null
        onClicked: root.host.invoke("folder", root.selected.id)
      }
    }
    Text {
      objectName: "themeSourceMetadata"
      width: parent.width
      text: root.selected ? root.host.metadata(root.selected) : ""
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      maximumLineCount: 3
      elide: Text.ElideRight
      color: Qt.alpha(Commons.Color.popups.text, 0.7)
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
    Row {
      width: parent.width
      spacing: Style.space(5)
      Ui.Button {
        objectName: "browseThemeBackgroundsButton"
        text: root.host.text(root.galleryOpen ? "backgrounds.back" : "backgrounds.browse")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: root.selected !== null && !root.host.busy
        onClicked: {
          root.renameOpen = false
          root.galleryOpen = !root.galleryOpen
          if (root.galleryOpen) root.host.invoke("backgrounds", root.selected.id)
        }
      }
      Ui.Button {
        objectName: "renameThemeButton"
        text: root.host.text("rename.button")
        tooltipText: root.host.text(root.selected && root.selected.canRename ? "rename.help" : "rename.unavailable")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy && root.selected !== null && root.selected.canRename === true
        onClicked: {
          root.galleryOpen = false
          root.renameOpen = !root.renameOpen
          if (root.renameOpen) { renameField.text = root.selected.name; renameField.forceActiveFocus() }
        }
      }
    }
    Column {
      width: parent.width
      visible: root.renameOpen
      spacing: Style.space(5)
      Ui.TextField {
        id: renameField
        objectName: "themeRenameField"
        width: parent.width
        maximumLength: 80
        foreground: Commons.Color.popups.text
        font.family: root.host.themeFont
        selectByMouse: true
        enabled: !root.host.busy
        onAccepted: if (saveName.enabled) root.saveName(text.trim())
        Keys.onEscapePressed: { root.renameOpen = false; search.forceActiveFocus() }
      }
      Text {
        width: parent.width
        text: root.host.text("rename.help")
        textFormat: Text.PlainText
        wrapMode: Text.WordWrap
        color: Qt.alpha(Commons.Color.popups.text, 0.7)
        font.family: root.host.themeFont
        font.pixelSize: Style.font.caption
      }
      Row {
        spacing: Style.space(5)
        Ui.Button {
          id: saveName
          objectName: "saveThemeNameButton"
          text: root.host.text("rename.save")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          enabled: !root.host.busy && root.selected !== null && renameField.text.trim() !== ""
          onClicked: root.saveName(renameField.text.trim())
        }
        Ui.Button {
          objectName: "resetThemeNameButton"
          text: root.host.text("rename.reset")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          enabled: !root.host.busy && root.selected !== null && root.selected.renamed === true
          onClicked: root.saveName("")
        }
        Ui.Button {
          objectName: "cancelThemeRenameButton"
          text: root.host.text("rename.cancel")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          onClicked: { root.renameOpen = false; search.forceActiveFocus() }
        }
      }
    }
  }
  Ui.PanelSeparator { id: divider; width: parent.width; foreground: Commons.Color.popups.text }
  ListView {
    id: list
    objectName: "themesList"
    width: parent.width
    height: root.galleryOpen ? 0 : root.remainingHeight
    visible: !root.galleryOpen
    model: root.results
    clip: true
    spacing: Style.space(4)
    boundsBehavior: Flickable.StopAtBounds
    Controls.ScrollBar.vertical: Controls.ScrollBar { id: scroll; policy: Controls.ScrollBar.AsNeeded }
    Keys.onEscapePressed: search.forceActiveFocus()
    delegate: Column {
      id: row
      required property var modelData
      width: list.width - (scroll.visible ? scroll.width + Style.space(4) : 0)
      spacing: Style.space(2)
      Row {
        width: parent.width
        spacing: Style.space(3)
        Ui.Button {
          id: nameButton
          anchors.verticalCenter: parent.verticalCenter
          objectName: "selectThemeButton"
          width: Math.max(0, row.width - favoriteButton.width - applyButton.width - updateButton.width - Style.space(9))
          text: row.modelData.name
          selected: root.selected !== null && root.selected.id === row.modelData.id
          leftAlign: true
          tooltipText: root.host.metadata(row.modelData)
          fontFamily: root.host.themeFont
          foreground: row.modelData.active ? Commons.Color.accent : Commons.Color.popups.text
          focusable: true
          onClicked: root.selectedId = row.modelData.id
        }
        Ui.Button {
          id: favoriteButton
          anchors.verticalCenter: parent.verticalCenter
          objectName: "favoriteThemeButton"
          text: row.modelData.favorite ? "★" : "☆"
          fontSize: Style.font.body * 2.25
          tooltipText: root.host.text("themes.favorite")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          enabled: !root.host.busy
          onClicked: root.host.invoke("favorite", row.modelData.id)
        }
        Ui.Button {
          id: updateButton
          anchors.verticalCenter: parent.verticalCenter
          objectName: "updateThemeButton"
          text: "󰚰"
          tooltipText: root.host.updateText(row.modelData)
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          enabled: !root.host.busy && row.modelData.update.canUpdate
          visible: ["available", "ahead", "diverged", "error"].indexOf(row.modelData.update.status) !== -1
          width: visible ? implicitWidth : 0
          onClicked: root.host.invoke("update", row.modelData.id)
        }
        Ui.Button {
          id: applyButton
          anchors.verticalCenter: parent.verticalCenter
          objectName: "applyThemeButton"
          text: root.host.text(row.modelData.active ? "themes.active" : "themes.apply")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.accent
          focusable: true
          enabled: !root.host.busy && !row.modelData.active
          onClicked: { root.selectedId = row.modelData.id; root.host.invoke("apply", row.modelData.id) }
        }
      }
      Text {
        width: parent.width
        text: root.host.updateText(row.modelData)
        textFormat: Text.PlainText
        elide: Text.ElideRight
        color: Qt.alpha(Commons.Color.popups.text, 0.65)
        font.family: root.host.themeFont
        font.pixelSize: Style.font.caption
      }
    }
    Text {
      anchors.centerIn: parent
      width: parent.width
      visible: root.results.length === 0 && !root.host.busy
      text: root.host.text("themes.empty")
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      color: Commons.Color.popups.text
      font.family: root.host.themeFont
      font.pixelSize: Style.font.body
    }
  }
  BackgroundBrowser {
    id: backgrounds
    objectName: "themeBackgroundBrowser"
    host: root.host
    themeId: root.selectedThemeId
    width: parent.width
    height: root.galleryOpen ? root.remainingHeight : 0
    visible: root.galleryOpen
  }
}
