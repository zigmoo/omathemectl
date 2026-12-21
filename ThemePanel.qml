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
  property string checkedUrl: ""
  property bool galleryOpen: false
  property bool renameOpen: false
  property bool copyMode: false
  property bool copyFolderEdited: false
  readonly property string copyFolderId: {
    const normalized = copySlug.text.trim().toLowerCase().replace(/\s+/g, "-")
    return /^[a-z0-9][a-z0-9_-]{0,119}$/.test(normalized) ? normalized : ""
  }
  readonly property bool copyFolderTaken: copyFolderId !== "" && host.themes.some(function(theme) { return theme.id === copyFolderId })
  property string pendingCopyId: ""
  property string pendingRenameId: ""
  property bool installingUrl: false
  property var pendingFavorites: ({})
  property string favoriteInFlight: ""
  function favoritePending(id) { return pendingFavorites[id] !== undefined }
  function requestFavorite(theme) {
    if (favoritePending(theme.id)) return
    var pending = Object.assign({}, pendingFavorites)
    pending[theme.id] = !theme.favorite
    pendingFavorites = pending
    sendFavorite()
  }
  function sendFavorite() {
    if (root.host.busy || favoriteInFlight !== "") return
    var ids = Object.keys(pendingFavorites)
    if (!ids.length) return
    favoriteInFlight = ids[0]
    root.host.invoke("favorite", favoriteInFlight, pendingFavorites[favoriteInFlight] ? "true" : "false")
  }
  function saveName(name) {
    if (copyMode) {
      pendingCopyId = copyFolderId
      root.host.invoke("save-as", root.selected.id, JSON.stringify({name: name, id: pendingCopyId}))
      return
    }
    pendingRenameId = root.selected.id
    root.host.invoke("rename", pendingRenameId, name)
  }
  function suggestedFolder(name) {
    return name.normalize("NFKD").toLowerCase().replace(/[\u0300-\u036f]/g, "")
      .replace(/[^a-z0-9_-]+/g, "-").replace(/^[-_]+|[-_]+$/g, "")
  }
  function startUrlCheck() {
    if (!root.searchIsUrl || root.host.busy) return
    var target = search.text.trim()
    if (target === "" || target === root.checkedUrl) return
    root.checkedUrl = target
    root.host.invoke("check-url", target)
  }
  Timer {
    id: urlCheckTimer
    interval: 250
    onTriggered: root.startUrlCheck()
  }
  Connections {
    target: root.host
    function onBusyChanged() {
      if (!root.host.busy) {
        if (root.favoriteInFlight !== "") {
          var id = root.favoriteInFlight
          var confirmed = root.host.themes.some(function(theme) { return theme.id === id && theme.favorite === root.pendingFavorites[id] })
          if (!root.host.failed && !confirmed) { root.host.failed = true; root.host.message = root.host.text("themes.favoriteFailed") }
          var remaining = Object.assign({}, root.pendingFavorites)
          delete remaining[id]
          root.pendingFavorites = remaining
          root.favoriteInFlight = ""
          if (confirmed) Qt.callLater(function() {
            for (var i = 0; i < root.results.length; i++) if (root.results[i].id === id) { list.positionViewAtIndex(i, ListView.Contain); break }
          })
        }
        Qt.callLater(root.sendFavorite)
      }
      if (!root.host.busy && root.pendingCopyId !== "") {
        if (!root.host.failed) {
          for (var i = 0; i < root.host.themes.length; i++) if (root.host.themes[i].id === root.pendingCopyId) root.selectedId = root.pendingCopyId
          root.renameOpen = false
          root.copyMode = false
        }
        root.pendingCopyId = ""
      }
      if (!root.host.busy && root.pendingRenameId !== "") {
        if (!root.host.failed && root.selected && root.selected.id === root.pendingRenameId) renameField.text = root.selected.name
        root.pendingRenameId = ""
      }
      if (!root.host.busy && root.installingUrl) root.installingUrl = false
      if (!root.host.busy && root.urlCandidate && root.urlCandidate.installed) {
        for (var j = 0; j < root.host.themes.length; j++) if (root.host.themes[j].id === root.urlCandidate.id) { root.selectedId = root.urlCandidate.id; break }
      }
      if (!root.host.busy && root.searchIsUrl && search.text.trim() !== root.checkedUrl && !urlCheckTimer.running) {
        urlCheckTimer.restart()
      }
    }
  }
  readonly property bool searchIsUrl: /^https:\/\/\S+/.test(search.text.trim())
  readonly property var urlCandidate: checkedUrl !== "" && checkedUrl === search.text.trim() ? host.urlCandidate : null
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
  SearchField {
    id: search
    clearLabel: root.host.text("search.clear")
    objectName: "themeSearchField"
    width: parent.width
    maximumLength: 2048
    placeholderText: root.host.text("themes.search")
    font.family: root.host.themeFont
    foreground: Commons.Color.popups.text
    selectByMouse: true
    onTextChanged: {
      list.positionViewAtBeginning()
      var trimmed = text.trim()
      if (trimmed !== root.checkedUrl) root.checkedUrl = ""
      if (/^https:\/\/\S+/.test(trimmed)) urlCheckTimer.restart()
      else urlCheckTimer.stop()
    }
    onAccepted: {
      if (root.host.busy) return
      if (root.searchIsUrl) {
        if (!root.urlCandidate) {
          root.checkedUrl = text.trim()
          root.host.invoke("check-url", root.checkedUrl)
        } else if (!root.urlCandidate.installed) {
          root.installingUrl = true
          root.host.invoke("install-url", root.checkedUrl)
        } else if (!root.urlCandidate.active) {
          root.selectedId = root.urlCandidate.id
          root.host.invoke("apply", root.urlCandidate.id)
        }
      } else if (root.results.length === 0 && text.trim() !== "" && typeof root.host.searchInstall === "function") {
        root.host.searchInstall(text.trim())
      }
    }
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
      source: root.galleryOpen && backgrounds.selectedImage ? backgrounds.selectedImage.url
        : root.urlCandidate && !root.urlCandidate.installed ? (root.urlCandidate.preview || "")
        : root.selected ? root.selected.preview : ""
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
        model: root.urlCandidate && !root.urlCandidate.installed ? (root.urlCandidate.palette || []) : root.selected ? root.selected.palette : []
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
        width: Math.max(0, parent.width - sourceButton.width - Style.space(5))
        anchors.verticalCenter: parent.verticalCenter
        text: root.urlCandidate && !root.urlCandidate.installed ? root.urlCandidate.name : root.selected ? root.selected.name : ""
        textFormat: Text.PlainText
        color: Commons.Color.popups.text
        elide: Text.ElideRight
        font.family: root.host.themeFont
        font.pixelSize: Style.font.body
      }
      Ui.PanelActionButton {
        id: sourceButton
        objectName: "themeSourceButton"
        iconText: "󰋽"
        tooltipText: root.selected ? root.host.text("themes.about").arg(root.selected.name) : ""
        visible: !(root.urlCandidate && !root.urlCandidate.installed) && root.selected !== null && root.selected.sourceUrl !== ""
        width: visible ? implicitWidth : 0
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy && visible
        onClicked: root.host.invoke("source", root.selected.id)
      }
    }
    Text {
      objectName: "themeSourceMetadata"
      width: parent.width
      text: root.urlCandidate && !root.urlCandidate.installed ? root.host.text("themes.urlPreview").arg(root.urlCandidate.repo) : root.selected ? root.host.metadata(root.selected) : ""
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
      visible: !(root.urlCandidate && !root.urlCandidate.installed)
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
          root.copyMode = false
          root.renameOpen = !root.renameOpen
          if (root.renameOpen) { renameField.text = root.selected.name; renameField.forceActiveFocus() }
        }
      }
      Ui.Button {
        objectName: "saveThemeAsButton"
        text: root.host.text("copy.button")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy && root.selected !== null && root.selected.canRename === true
        onClicked: {
          root.galleryOpen = false
          root.copyMode = true
          root.renameOpen = true
          root.copyFolderEdited = false
          renameField.text = root.selected.name
          copySlug.text = root.selected.id.slice(0, 113) + "-custom"
          renameField.forceActiveFocus()
          renameField.selectAll()
        }
      }
    }
    Column {
      width: parent.width
      visible: root.renameOpen
      spacing: Style.space(5)
      Text {
        visible: root.copyMode
        text: root.host.text("copy.name")
        textFormat: Text.PlainText
        color: Commons.Color.popups.text
        font.family: root.host.themeFont
        font.pixelSize: Style.font.caption
      }
      Ui.TextField {
        id: renameField
        objectName: "themeRenameField"
        width: parent.width
        maximumLength: 80
        foreground: Commons.Color.popups.text
        font.family: root.host.themeFont
        selectByMouse: true
        enabled: !root.host.busy
        onTextEdited: if (root.copyMode && !root.copyFolderEdited) copySlug.text = root.suggestedFolder(text)
        onAccepted: if (saveName.enabled) root.saveName(text.trim())
        Keys.onEscapePressed: { root.renameOpen = false; search.forceActiveFocus() }
      }
      Text {
        visible: root.copyMode
        text: root.host.text("copy.folder")
        textFormat: Text.PlainText
        color: Commons.Color.popups.text
        font.family: root.host.themeFont
        font.pixelSize: Style.font.caption
      }
      Ui.TextField {
        id: copySlug
        objectName: "savedThemeIdentifierField"
        width: parent.width
        visible: root.copyMode
        maximumLength: 120
        placeholderText: root.host.text("copy.identifier")
        foreground: Commons.Color.popups.text
        font.family: root.host.themeFont
        selectByMouse: true
        enabled: !root.host.busy
        onTextEdited: root.copyFolderEdited = true
        onAccepted: if (saveName.enabled) root.saveName(renameField.text.trim())
        Keys.onEscapePressed: { root.renameOpen = false; search.forceActiveFocus() }
      }
      Text {
        objectName: "themeCopyHelp"
        width: parent.width
        text: !root.copyMode ? root.host.text("rename.help")
          : root.copyFolderId === "" ? root.host.text("copy.invalidFolder")
          : root.copyFolderTaken ? root.host.text("copy.folderTaken").arg(root.copyFolderId)
          : root.host.text("copy.help").arg(root.copyFolderId)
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
          text: root.host.text(root.copyMode ? "copy.save" : "rename.save")
          fontFamily: root.host.themeFont
          foreground: Commons.Color.popups.text
          focusable: true
          enabled: !root.host.busy && root.selected !== null && renameField.text.trim() !== ""
            && (!root.copyMode || (root.copyFolderId !== "" && !root.copyFolderTaken))
          onClicked: root.saveName(renameField.text.trim())
        }
        Ui.Button {
          objectName: "resetThemeNameButton"
          visible: !root.copyMode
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
          enabled: !root.host.busy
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
    height: (root.galleryOpen || root.searchIsUrl) ? 0 : root.remainingHeight
    visible: !root.galleryOpen && !root.searchIsUrl
    model: root.results
    clip: true
    spacing: Style.space(4)
    boundsBehavior: Flickable.StopAtBounds
    Controls.ScrollBar.vertical: Controls.ScrollBar { id: scroll; policy: Controls.ScrollBar.AsNeeded }
    Keys.onEscapePressed: search.forceActiveFocus()
    delegate: Rectangle {
      id: row
      required property var modelData
      readonly property bool applyHovered: applyButton.hot
      width: list.width - (scroll.visible ? scroll.width + Style.space(4) : 0)
      height: rowContent.implicitHeight
      color: row.applyHovered ? Style.hoverFillFor(Commons.Color.popups.text, Commons.Color.accent) : "transparent"
      Column {
        id: rowContent
        width: parent.width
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
            hasCursor: row.applyHovered
            leftAlign: true
            tooltipText: root.host.metadata(row.modelData)
            fontFamily: root.host.themeFont
            foreground: row.modelData.active ? Commons.Color.accent : Commons.Color.popups.text
            focusable: true
            onClicked: root.selectedId = row.modelData.id
          }
          Ui.PanelActionButton {
            id: favoriteButton
            anchors.verticalCenter: parent.verticalCenter
            objectName: "favoriteThemeButton"
            iconText: root.favoritePending(row.modelData.id) ? "…" : row.modelData.favorite ? "★" : "☆"
            fontSize: Style.font.body * 2.25
            size: Math.round(fontSize + Style.space(12)) | 1
            tooltipText: root.host.text(root.favoritePending(row.modelData.id) ? "working.favorite" : "themes.favorite")
            fontFamily: root.host.themeFont
            foreground: Commons.Color.popups.text
            focusable: true
            enabled: !root.favoritePending(row.modelData.id)
            onClicked: root.requestFavorite(row.modelData)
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
    }
    Column {
      anchors.centerIn: parent
      width: parent.width
      spacing: Style.space(8)
      visible: root.results.length === 0 && !root.host.busy
      Text {
        width: parent.width
        text: root.host.text("themes.empty")
        textFormat: Text.PlainText
        wrapMode: Text.WordWrap
        color: Commons.Color.popups.text
        font.family: root.host.themeFont
        font.pixelSize: Style.font.body
      }
      Ui.Button {
        objectName: "delegateSearchToInstallButton"
        visible: search.text.trim() !== "" && typeof root.host.searchInstall === "function"
        text: root.host.text("themes.searchInInstall")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.accent
        focusable: true
        onClicked: root.host.searchInstall(search.text.trim())
      }
    }
  }
  Column {
    id: urlPrompt
    objectName: "themeSearchUrlPrompt"
    width: parent.width
    height: visible ? root.remainingHeight : 0
    visible: !root.galleryOpen && root.searchIsUrl
    spacing: Style.space(8)
    Text {
      visible: root.urlCandidate !== null
      width: parent.width
      text: root.urlCandidate ? root.urlCandidate.name : ""
      textFormat: Text.PlainText
      elide: Text.ElideRight
      color: Commons.Color.popups.text
      font.family: root.host.themeFont
      font.pixelSize: Style.font.body
      font.bold: true
    }
    Text {
      visible: root.urlCandidate !== null && root.urlCandidate.repo !== ""
      width: parent.width
      text: root.urlCandidate ? root.urlCandidate.repo : ""
      textFormat: Text.PlainText
      elide: Text.ElideRight
      color: Qt.alpha(Commons.Color.popups.text, 0.7)
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
    Text {
      width: parent.width
      text: root.urlCandidate
        ? (root.urlCandidate.active ? root.host.text("themes.urlActive").arg(root.urlCandidate.name)
          : root.urlCandidate.installed ? root.host.text("themes.urlInstalled").arg(root.urlCandidate.name)
          : root.host.text("themes.urlFound").arg(root.urlCandidate.name))
        : (root.host.busy || urlCheckTimer.running || root.checkedUrl !== search.text.trim())
          ? root.host.text("working.check-url")
          : (root.host.message || root.host.text("themes.urlNotFound"))
      textFormat: Text.PlainText
      wrapMode: Text.WordWrap
      color: !root.urlCandidate && root.host.failed ? Commons.Color.urgent : Qt.alpha(Commons.Color.popups.text, 0.75)
      font.family: root.host.themeFont
      font.pixelSize: Style.font.caption
    }
    Row {
      spacing: Style.space(6)
      Ui.Button {
        objectName: "checkThemeUrlButton"
        visible: root.urlCandidate === null && !root.host.busy && !urlCheckTimer.running && root.checkedUrl === search.text.trim()
        text: root.host.text("themes.checkUrl")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.accent
        focusable: true
        enabled: !root.host.busy
        onClicked: {
          root.checkedUrl = ""
          root.startUrlCheck()
        }
      }
      Ui.Button {
        id: installFoundButton
        objectName: "installFoundThemeButton"
        visible: root.urlCandidate !== null
        readonly property bool installing: root.installingUrl && root.host.busy
        text: !root.urlCandidate ? ""
          : installing ? root.host.text("install.installingButton")
          : root.urlCandidate.active ? root.host.text("themes.active")
          : root.urlCandidate.installed ? root.host.text("themes.apply")
          : root.host.text("install.action")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.accent
        focusable: true
        enabled: !root.host.busy && root.urlCandidate !== null && !root.urlCandidate.active
        onInstallingChanged: if (!installing) opacity = 1
        SequentialAnimation on opacity {
          running: installFoundButton.installing && Style.duration(700) > 0
          loops: Animation.Infinite
          NumberAnimation { to: 0.45; duration: Style.duration(700); easing.type: Easing.InOutSine }
          NumberAnimation { to: 1.0; duration: Style.duration(700); easing.type: Easing.InOutSine }
        }
        onClicked: {
          if (root.urlCandidate.installed) {
            root.selectedId = root.urlCandidate.id
            root.host.invoke("apply", root.urlCandidate.id)
          } else {
            root.installingUrl = true
            root.host.invoke("install-url", root.checkedUrl)
          }
        }
      }
      Ui.Button {
        objectName: "clearThemeUrlButton"
        text: root.host.text("install.clear")
        fontFamily: root.host.themeFont
        foreground: Commons.Color.popups.text
        focusable: true
        enabled: !root.host.busy
        onClicked: { search.clear(); search.forceActiveFocus() }
      }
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
